<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Files\Signatures;
use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Note;
use HighSolutions\TranslationManager\Models\Translation;

/**
 * Deletes keys, restores deleted ones, and deletes them for good.
 *
 * A delete takes the key out of the lang file of every language at once.
 * Version control holds the key until someone commits those files, so every
 * row stays as a marker with the status deleted: the Importer removes the
 * key again after each deploy that brings it back, and the marker keeps the
 * text for a restore.
 */
class Deleter
{

    public function __construct(
        protected LangFiles $files,
        protected Signatures $signatures,
        protected WriteLock $lock,
    ) {
    }

    /**
     * Delete a key in every language.
     *
     * Each language is its own step, with the file written last. When one
     * fails, the languages before it stay deleted and a second delete
     * finishes the rest.
     *
     * @throws LangFileException  The key doesn't exist, or a file could not be written.
     */
    public function delete(string $group, string $key, ?Actor $actor = null): void
    {
        $actor ??= Actor::current();

        $this->lock->run(function () use ($group, $key, $actor) {
            $this->signatures->refresh();

            // With the deleted rows: a language may be deleted already while its file holds the key again.
            $rows = Translation::withDeleted()->where('group', $group)->where('key', $key)->get()->keyBy('locale');
            $locales = array_unique(array_merge($this->files->localesOf($group), $rows->keys()->all()));

            if ($locales === []) {
                throw new LangFileException('Unknown file.', 'errors.unknownFile');
            }

            foreach ($locales as $locale) {
                $locale = (string) $locale;
                $inFile = $this->files->localeExists($locale) ? ($this->files->read($locale, $group)[$key] ?? null) : null;
                $row = $rows[$locale] ?? null;

                // Nothing here, or deleted already by a second click or by someone else.
                if ($inFile === null && ($row === null || in_array($row->status, Translation::GONE, true))) {
                    continue;
                }

                // Deleted for good, and the file holds the key again: only the file is put right.
                if ($row?->status === Translation::STATUS_PURGED) {
                    $this->transaction(function () use ($row, $inFile) {
                        $row->fill(['base_value' => $inFile])->save();
                        $this->files->write($row->locale, $row->group, [$row->key => null]);
                    });

                    continue;
                }

                $row ??= new Translation(['locale' => $locale, 'group' => $group, 'key' => $key, 'value' => $inFile]);
                // A text that waits for a commit knows what version control holds; for the others the file says it.
                $base = $row->status === Translation::STATUS_PUBLISHED ? $row->base_value : $inFile;
                $old = $row->value ?? $inFile;

                $this->transaction(function () use ($row, $old, $base, $inFile, $actor) {
                    $row->fill($this->stamp($actor) + ['value' => $old, 'base_value' => $base, 'status' => Translation::STATUS_DELETED])->save();
                    $this->log($row, Change::ACTION_DELETE, $old, null, $actor);

                    // Last, so a failed write rolls the row back.
                    if ($inFile !== null) {
                        $this->files->write($row->locale, $row->group, [$row->key => null]);
                    }
                });
            }

            if ($rows->isEmpty() && !Translation::withDeleted()->where('group', $group)->where('key', $key)->exists()) {
                throw new LangFileException("The key [{$key}] does not exist.", 'errors.noKey');
            }
        });
    }

    /**
     * Put a deleted key back in every language, with the texts it had.
     *
     * A text that equals what version control holds is saved again; any
     * other waits for a commit, or is a conflict when the file holds the key
     * again with another text. The texts are not checked: they are put back
     * exactly as they were deleted.
     *
     * @throws LangFileException  The key isn't deleted, none of its languages exists, or a file could not be written.
     */
    public function restore(string $group, string $key, ?Actor $actor = null): void
    {
        $actor ??= Actor::current();

        $this->lock->run(function () use ($group, $key, $actor) {
            $this->signatures->refresh();

            // The source language first: the others place the key after the same neighbour.
            $source = $this->files->sourceLocale();
            $rows = Translation::onlyDeleted()->where('group', $group)->where('key', $key)->get()
                ->sortBy(fn ($row) => $row->locale !== $source)->values();

            if ($rows->isEmpty()) {
                throw new LangFileException("The key [{$key}] is not deleted.", 'errors.notDeleted');
            }

            $restored = 0;

            foreach ($rows as $row) {
                // A language that is gone has no file to restore into.
                if (!$this->files->localeExists($row->locale)) {
                    continue;
                }

                $inFile = $this->files->read($row->locale, $group)[$key] ?? null;
                $base = $inFile ?? $row->base_value;
                // A key that had no text takes the one version control has brought since.
                $text = $row->value ?? $base;
                $saved = $text !== null && $text === $base;
                // The file holds another text for the key again: a person decides, nothing is overwritten.
                $conflict = $inFile !== null && !$saved;

                $this->transaction(function () use ($row, $text, $base, $saved, $conflict, $inFile, $actor) {
                    $row->fill($this->stamp($actor) + [
                        'value' => $text,
                        'base_value' => $saved ? null : ($conflict ? $row->base_value : $base),
                        'status' => $saved ? Translation::STATUS_SAVED : ($conflict ? Translation::STATUS_CONFLICT : Translation::STATUS_PUBLISHED),
                    ])->save();
                    $this->log($row, Change::ACTION_UNDELETE, null, $text, $actor);

                    // Last, so a failed write rolls the row back.
                    if ($text !== null && $inFile === null) {
                        $this->files->write($row->locale, $row->group, [$row->key => $text]);
                    }
                });

                $restored++;
            }

            if ($restored === 0) {
                throw new LangFileException('No language of the key exists any more.', 'errors.unknownFile');
            }
        });
    }

    /**
     * Delete a deleted key for good: it leaves the deleted keys and can't be
     * restored. The change log keeps the texts it had; its notes go.
     *
     * A language whose removal is in version control loses its row. Where
     * version control still holds the key, the row stays without its text,
     * as a marker: a deploy would otherwise bring the key back. The Importer
     * drops it when a deploy comes without the key.
     *
     * @throws LangFileException  The key isn't deleted.
     */
    public function purge(string $group, string $key, ?Actor $actor = null): void
    {
        $actor ??= Actor::current();

        $this->lock->run(function () use ($group, $key, $actor) {
            $rows = Translation::onlyDeleted()->where('group', $group)->where('key', $key)->get();

            if ($rows->isEmpty()) {
                throw new LangFileException("The key [{$key}] is not deleted.", 'errors.notDeleted');
            }

            $this->transaction(function () use ($rows, $actor, $group, $key) {
                // The notes were kept for a restore, and there is none after this.
                Note::where('group', $group)->where('key', $key)->delete();

                foreach ($rows as $row) {
                    $this->log($row, Change::ACTION_PURGE, $row->value, null, $actor);

                    if ($row->base_value === null) {
                        $row->delete();
                    } else {
                        $row->fill($this->stamp($actor) + ['value' => null, 'ai' => false, 'status' => Translation::STATUS_PURGED])->save();
                    }
                }
            });
        });
    }

    protected function transaction(\Closure $work): void
    {
        Translation::resolveConnection(config('translation-tool.connection'))->transaction($work);
    }

    protected function stamp(Actor $actor): array
    {
        return ['changed_by' => $actor->id, 'changed_by_type' => $actor->type, 'changed_by_name' => $actor->name, 'changed_at' => now()];
    }

    protected function log(Translation $row, string $action, ?string $old, ?string $new, Actor $actor): void
    {
        Change::create([
            'app' => config('translation-tool.app'),
            'locale' => $row->locale,
            'group' => $row->group,
            'key' => $row->key,
            'action' => $action,
            'old_value' => $old,
            'new_value' => $new,
            'user_id' => $actor->id,
            'user_type' => $actor->type,
            'user_name' => $actor->name,
        ]);
    }

}
