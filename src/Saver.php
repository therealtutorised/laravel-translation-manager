<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Checks\TextChecker;
use HighSolutions\TranslationManager\Find\KeyCode;
use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Files\Signatures;
use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;

/**
 * Saves texts: every save is written into the lang file at once.
 */
class Saver
{

    public function __construct(
        protected LangFiles $files,
        protected Signatures $signatures,
        protected WriteLock $lock,
        protected TextChecker $checker,
    ) {
    }

    /**
     * Save one text. Returns the row's status afterwards.
     *
     * @throws LangFileException  Nothing was saved.
     */
    public function save(string $locale, string $group, string $key, string $text, ?Actor $actor = null): string
    {
        return $this->saveMany($locale, $group, [$key => $text], $actor)[$key];
    }

    /**
     * Save several texts of one lang file; the file is written once.
     *
     * A text is written only when the file still holds what the tool expects:
     * the row's text, or the text from before the change (a deploy reset the
     * file). When the file holds a third text, the row keeps the new text as
     * a conflict and the file is left alone.
     *
     * Machine translations ($ai) fill only texts that are still missing, are
     * held to the translator checks and keep the AI mark until a person
     * confirms or edits them. A key that got a text meanwhile is left out.
     *
     * @param  array<string, string>  $texts  Dotted key => text.
     * @param  bool  $strict  Hold an admin's texts to the translator checks too: the texts were written by someone else.
     * @return array<string, string>  Dotted key => status afterwards.
     *
     * @throws LangFileException  Nothing was saved.
     */
    public function saveMany(string $locale, string $group, array $texts, ?Actor $actor = null, bool $ai = false, bool $strict = false): array
    {
        $actor ??= Actor::current();

        return $this->lock->run(function () use ($locale, $group, $texts, $actor, $ai, $strict) {
            if (!$this->files->localeExists($locale) || !$this->files->groupExists($group)) {
                throw new LangFileException('Unknown language or file.', 'errors.unknownFile');
            }

            $this->signatures->refresh();

            // Read just before writing, so a deploy in between isn't overwritten.
            $fileTexts = $this->files->read($locale, $group);
            $rows = Translation::where('locale', $locale)->where('group', $group)
                ->whereIn('key', array_map('strval', array_keys($texts)))->get()->keyBy('key');

            $sourceLocale = $this->files->sourceLocale();
            $isSource = $sourceLocale === null || $sourceLocale === $locale;
            $sourceTexts = $isSource ? $fileTexts : $this->files->read($sourceLocale, $group);
            $strict = $ai || $strict || !app(Access::class)->isAdmin();
            $deleted = $this->deletedKeys($group, array_keys($texts));

            $write = [];
            $changed = [];
            $log = [];
            $statuses = [];

            foreach ($texts as $key => $text) {
                $key = (string) $key;
                // A text copied from a page in find mode carries key codes.
                $text = KeyCode::strip((string) $text);

                // A page opened before the delete can still send a text for the key.
                if (isset($deleted[$key])) {
                    if ($ai) {
                        continue;
                    }

                    throw new LangFileException("The key [{$key}] is deleted.", $deleted[$key], ['key' => $key]);
                }

                if ($text === '') {
                    throw new LangFileException('A text can not be empty.', 'errors.empty');
                }

                $inFile = $fileTexts[$key] ?? null;
                $row = $rows[$key] ?? new Translation(['locale' => $locale, 'group' => $group, 'key' => $key]);
                $pending = $row->exists && $row->value !== null && $row->status !== Translation::STATUS_SAVED;

                // Someone wrote this text while the model was busy; theirs stays.
                if ($ai && ((string) $inFile !== '' || ($row->exists && $row->value !== null))) {
                    continue;
                }

                $stamp = ['value' => $text, 'ai' => $ai, 'changed_by' => $actor->id, 'changed_by_type' => $actor->type, 'changed_by_name' => $actor->name, 'changed_at' => now()];

                if ($inFile === null && in_array('', explode('.', $key), true)) {
                    throw new LangFileException('Not a valid key.', 'errors.key');
                }

                // The file's own text is taken as it is; anything new is checked.
                if ($text !== $inFile) {
                    $this->checker->check($text, $sourceTexts[$key] ?? null, $isSource, $strict);
                }

                // Taking over the file's text settles a conflict: the row follows the file again.
                if ($pending && $text === $inFile && $inFile !== $row->value) {
                    $log[] = [$row, Change::ACTION_KEEP, $row->value, $text];
                    $changed[] = $row->fill($stamp + ['status' => Translation::STATUS_SAVED, 'base_value' => null]);
                    $statuses[$key] = Translation::STATUS_SAVED;
                    continue;
                }

                if ($pending && $inFile !== $row->value && $inFile !== $row->base_value) {
                    $changed[] = $row->fill($stamp + ['status' => Translation::STATUS_CONFLICT]);
                    $log[] = [$row, Change::ACTION_CONFLICT, $inFile, $text];
                    $statuses[$key] = Translation::STATUS_CONFLICT;
                    continue;
                }

                // A saved or new row follows the file: its text is what version control holds.
                $base = $pending ? $row->base_value : $inFile;
                $old = $pending ? $row->value : $inFile;

                if ($text === $old && $text === $inFile) {
                    // Nothing to change; a text the tool hasn't stored yet gets its row.
                    if (!$row->exists || $row->value === null) {
                        $changed[] = $row->fill(['value' => $text, 'status' => Translation::STATUS_SAVED]);
                    }
                    $statuses[$key] = $row->status;
                    continue;
                }

                if ($text !== $inFile) {
                    $write[$key] = $text;
                }

                $back = $text === $base;
                $changed[] = $row->fill($stamp + [
                    'status' => $back ? Translation::STATUS_SAVED : Translation::STATUS_PUBLISHED,
                    'base_value' => $back ? null : $base,
                ]);
                $log[] = [$row, $ai ? Change::ACTION_AI : Change::ACTION_EDIT, $old, $text];
                $statuses[$key] = $row->status;
            }

            Translation::resolveConnection(config('translation-tool.connection'))->transaction(function () use ($changed, $log, $actor, $locale, $group, $write) {
                foreach ($changed as $row) {
                    $row->save();
                }

                Change::insert(array_map(fn ($entry) => [
                    'app' => config('translation-tool.app'),
                    'locale' => $entry[0]->locale,
                    'group' => $entry[0]->group,
                    'key' => $entry[0]->key,
                    'action' => $entry[1],
                    'old_value' => $entry[2],
                    'new_value' => $entry[3],
                    'user_id' => $actor->id,
                    'user_type' => $actor->type,
                    'user_name' => $actor->name,
                    'created_at' => now(),
                ], $log));

                // Last, so a failed write rolls the rows back and a failed row leaves the file alone.
                $this->files->write($locale, $group, $write);
            });

            return $statuses;
        });
    }

    /**
     * Settle a conflict: the file holds a third text, usually a developer's.
     *
     * Keeping the file's text makes the row follow the file again, or removes
     * it when the file has no such key. Keeping the tool's text, or a new one,
     * writes it over the file; the file's text becomes the text before the
     * change, since version control holds it. Returns the status afterwards,
     * or null when the row was removed.
     *
     * @throws LangFileException  Nothing was changed.
     */
    public function resolve(string $locale, string $group, string $key, bool $keepFile, ?string $text = null, ?Actor $actor = null): ?string
    {
        $actor ??= Actor::current();

        return $this->lock->run(function () use ($locale, $group, $key, $keepFile, $text, $actor) {
            if (!$this->files->localeExists($locale) || !$this->files->groupExists($group)) {
                throw new LangFileException('Unknown language or file.', 'errors.unknownFile');
            }

            $this->signatures->refresh();

            $row = Translation::where('locale', $locale)->where('group', $group)->where('key', $key)->first();
            if ($row === null || $row->status !== Translation::STATUS_CONFLICT) {
                throw new LangFileException('This text has no conflict.', 'errors.noConflict');
            }

            $inFile = $this->files->read($locale, $group)[$key] ?? null;
            $old = $row->value;
            $text = $keepFile ? $inFile : (string) ($text ?? $row->value);

            if ($text === '') {
                throw new LangFileException('A text can not be empty.', 'errors.empty');
            }

            if ($text !== null && $text !== $inFile) {
                $sourceLocale = $this->files->sourceLocale();
                $isSource = $sourceLocale === null || $sourceLocale === $locale;
                $source = $isSource ? $inFile : ($this->files->read($sourceLocale, $group)[$key] ?? null);
                $this->checker->check($text, $source, $isSource, !app(Access::class)->isAdmin());
            }

            Translation::resolveConnection(config('translation-tool.connection'))->transaction(function () use ($row, $locale, $group, $key, $keepFile, $text, $inFile, $old, $actor) {
                if ($text === null) {
                    $row->delete();
                } else {
                    $row->fill([
                        'value' => $text,
                        'ai' => false,
                        'status' => $text === $inFile ? Translation::STATUS_SAVED : Translation::STATUS_PUBLISHED,
                        'base_value' => $text === $inFile ? null : $inFile,
                        'changed_by' => $actor->id,
                        'changed_by_type' => $actor->type,
                        'changed_by_name' => $actor->name,
                        'changed_at' => now(),
                    ])->save();
                }

                Change::create([
                    'app' => config('translation-tool.app'),
                    'locale' => $locale,
                    'group' => $group,
                    'key' => $key,
                    // Keeping the file's text writes nothing, so it must not count as the tool's write.
                    'action' => $keepFile ? Change::ACTION_KEEP : Change::ACTION_RESOLVE,
                    'old_value' => $old,
                    'new_value' => $text,
                    'user_id' => $actor->id,
                    'user_type' => $actor->type,
                    'user_name' => $actor->name,
                ]);

                // Last, so a failed write rolls the row back.
                if ($text !== null && $text !== $inFile) {
                    $this->files->write($locale, $group, [$key => $text]);
                }
            });

            return $text === null ? null : $row->status;
        });
    }

    /**
     * Clear the AI mark: a person has read these machine translations and
     * keeps them. Texts without the mark are left alone. Returns how many
     * were confirmed.
     *
     * @param  array<int, array{0: string, 1: string}>  $texts  [locale, dotted key] pairs.
     */
    public function confirm(string $group, array $texts, ?Actor $actor = null): int
    {
        $actor ??= Actor::current();
        $confirmed = 0;

        Translation::resolveConnection(config('translation-tool.connection'))->transaction(function () use ($group, $texts, $actor, &$confirmed) {
            foreach ($texts as [$locale, $key]) {
                $row = Translation::where('locale', $locale)->where('group', $group)->where('key', $key)->where('ai', true)->lockForUpdate()->first();
                if ($row === null) {
                    continue;
                }

                $row->update(['ai' => false]);
                Change::create([
                    'app' => config('translation-tool.app'),
                    'locale' => $locale,
                    'group' => $group,
                    'key' => $key,
                    'action' => Change::ACTION_CONFIRM,
                    'old_value' => $row->value,
                    'new_value' => $row->value,
                    'user_id' => $actor->id,
                    'user_type' => $actor->type,
                    'user_name' => $actor->name,
                ]);
                $confirmed++;
            }
        });

        return $confirmed;
    }

    /**
     * Those of the keys that are deleted in any language of the file, each
     * with the text that says why nothing is saved: a deleted key can be
     * restored, one deleted for good waits for its removal to be committed.
     *
     * @return array<string, string>  Dotted key => key of the error text.
     */
    protected function deletedKeys(string $group, array $keys): array
    {
        $rows = Translation::withDeleted()->whereIn('status', Translation::GONE)->where('group', $group)
            ->whereIn('key', array_map('strval', $keys))->toBase()->get(['key', 'status']);

        $deleted = [];
        foreach ($rows as $row) {
            if ($row->status === Translation::STATUS_DELETED || !isset($deleted[$row->key])) {
                $deleted[$row->key] = $row->status === Translation::STATUS_DELETED ? 'errors.deleted' : 'errors.purged';
            }
        }

        return $deleted;
    }

    /**
     * Add keys that have no text yet. They reach the lang files with their first text.
     *
     * @throws LangFileException  Nothing was added.
     */
    public function addKeys(string $group, array $keys, array $locales, ?Actor $actor = null): void
    {
        $actor ??= Actor::current();

        if (!$this->files->groupExists($group)) {
            throw new LangFileException('Unknown file.', 'errors.unknownFile');
        }

        $this->lock->run(function () use ($group, $keys, $locales, $actor) {
            // A deleted key comes back by restoring it, with its texts.
            foreach ($this->deletedKeys($group, $keys) as $key => $why) {
                throw new LangFileException("The key [{$key}] is deleted.", $why, ['key' => (string) $key]);
            }

            foreach ($keys as $key) {
                if (in_array('', explode('.', (string) $key), true)) {
                    continue;
                }

                foreach ($locales as $locale) {
                    $row = Translation::firstOrCreate(
                        ['locale' => $locale, 'group' => $group, 'key' => $key],
                        ['status' => Translation::STATUS_PUBLISHED],
                    );

                    if ($row->wasRecentlyCreated) {
                        Change::create([
                            'app' => config('translation-tool.app'),
                            'locale' => $locale,
                            'group' => $group,
                            'key' => $key,
                            'action' => Change::ACTION_ADD,
                            'user_id' => $actor->id,
                            'user_type' => $actor->type,
                            'user_name' => $actor->name,
                        ]);
                    }
                }
            }
        });
    }

}
