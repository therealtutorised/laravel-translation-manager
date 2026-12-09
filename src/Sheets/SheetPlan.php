<?php

namespace HighSolutions\TranslationManager\Sheets;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Checks\TextChecker;
use HighSolutions\TranslationManager\Checks\TextRejected;
use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;
use HighSolutions\TranslationManager\Service;

/**
 * Decides what an uploaded spreadsheet changes, and saves it.
 *
 * Every cell with a text ends up in one of these:
 *
 * - not listed: it is the tool's text already, or the person never touched
 *   it (the tool's text is newer than the download);
 * - a change: the person changed it and the tool's text is as downloaded;
 * - both changed: the tool's text changed too, so the person chooses;
 * - refused: it fails the checks, or the cell holds a formula or an error value;
 * - left out: an unknown file or key, the source language, a text outside
 *   the person's rights, and a few rarer reasons;
 * - conflict: the text has an open conflict, which is settled in the tool.
 *
 * An upload never removes a text and never adds a key. What the person may
 * change is decided here from their own access; the file's hidden sheet only
 * tells which cells they changed.
 */
class SheetPlan
{

    const CHANGE = 'change';

    const BOTH = 'both';

    const REFUSED = 'refused';

    const LEFT = 'left';

    const CONFLICT = 'conflict';

    /** The choices for a text both sides changed. */
    const MINE = 'mine';

    const TOOL = 'tool';

    /** @var array<string, array<string, string>>  "language|file" => the lang file's texts, read once. */
    protected array $read = [];

    public function __construct(
        protected Access $access,
        protected LangFiles $files,
        protected TextChecker $checker,
        protected Saver $saver,
        protected Service $service,
        protected WriteLock $lock,
    ) {
    }

    /**
     * Sort the cells of an upload, as SheetReader::read() returns it. Nothing is saved.
     *
     * An entry is [id, file, key, locale, case, mine, tool, reason, message]:
     * `mine` is the cell's text and `tool` the tool's; `reason` says why a
     * cell was left out or refused, and `message` is the failed check's text.
     * The id names the cell with both texts, so a choice made for it holds
     * only while the tool's text is still the one the person saw.
     *
     * @return array{entries: array<int, array<string, string|null>>, ignored: int, columns: string[]}  columns: headers that are no language of the application
     */
    public function make(array $upload): array
    {
        // Lang files are read again for every upload: a save may have written them since.
        $this->read = [];

        $source = $this->files->sourceLocale();
        $visible = $this->service->allLocales();
        $known = array_values(array_filter($upload['columns'] ?? [], fn ($locale) => is_string($locale) && $this->files->localeExists($locale)));
        $excluded = (array) config('translation-tool.exclude_groups', []);

        $formulas = $this->marks($upload['formulas'] ?? []);
        $twice = $this->marks($upload['twice'] ?? []);

        // A formula cell has no text of its own; it is listed like any other cell.
        $cells = $upload['cells'] ?? [];
        foreach ($upload['formulas'] ?? [] as [$file, $key, $locale]) {
            $cells[$file][$key][$locale] ??= '';
        }

        $entries = [];
        $ignored = 0;

        foreach ($cells as $file => $keys) {
            $file = (string) $file;
            $exists = $this->files->groupExists($file);
            $rows = $exists ? $this->rows($file, array_map('strval', array_keys($keys))) : [];

            foreach ($keys as $key => $texts) {
                $key = (string) $key;

                foreach ($texts as $locale => $mine) {
                    $locale = (string) $locale;
                    $mine = (string) $mine;
                    $mark = $file . '|' . $key . '|' . $locale;

                    if (!in_array($locale, $known, true)) {
                        continue;
                    }

                    $entry = fn (string $case, ?string $tool = null, ?string $reason = null, ?string $message = null) => [
                        'id' => substr(sha1(json_encode([$locale, $file, $key, $tool, $mine])), 0, 20),
                        'file' => $file, 'key' => $key, 'locale' => $locale, 'case' => $case,
                        'mine' => $mine, 'tool' => $tool, 'reason' => $reason, 'message' => $message,
                    ];

                    // Before anything is compared: a cell the person may not even see tells them nothing about the tool's text.
                    if (!in_array($locale, $visible, true) || !$this->access->canUseKey($file, $key)) {
                        $entries[] = $entry(self::LEFT, null, 'access');
                        continue;
                    }

                    if (!isset($rows[$key])) {
                        $entries[] = $entry(self::LEFT, null, 'unknown');
                        continue;
                    }

                    if (isset($formulas[$mark])) {
                        $entries[] = $entry(self::REFUSED, null, 'formula');
                        continue;
                    }

                    $tool = $rows[$key][$locale]['value'] ?? null;

                    if (isset($twice[$mark])) {
                        $entries[] = $entry(self::LEFT, $tool, 'twice');
                        continue;
                    }

                    $downloaded = is_array($upload['exported'][$file][$key] ?? null) && array_key_exists($locale, $upload['exported'][$file][$key]);
                    $exported = $downloaded ? $upload['exported'][$file][$key][$locale] : null;

                    // The tool's text already, or a cell the person never touched while the tool's text moved on.
                    if ($this->same($mine, $tool) || ($downloaded && $this->same($mine, $exported))) {
                        $ignored++;
                        continue;
                    }

                    $reason = match (true) {
                        $locale === $source => 'source',
                        !$this->access->canEdit($locale, $file, $key) => 'access',
                        in_array($file, $excluded, true) => 'excluded',
                        // The download left this text out, so the cell never held it.
                        $tool !== null && mb_strlen($tool) > SheetExporter::CELL_MAX => 'long',
                        default => null,
                    };

                    if ($reason !== null) {
                        $entries[] = $entry(self::LEFT, $tool, $reason);
                        continue;
                    }

                    if (($rows[$key][$locale]['status'] ?? null) === Translation::STATUS_CONFLICT) {
                        $entries[] = $entry(self::CONFLICT, $tool);
                        continue;
                    }

                    try {
                        // As a save checks it: the lang file's own text is taken as it is, anything else by the translator rules.
                        if ($mine !== ($this->fileTexts($locale, $file)[$key] ?? null)) {
                            $this->checker->check($mine, $source === null ? null : ($this->fileTexts($source, $file)[$key] ?? null), false, true);
                        }
                    } catch (TextRejected $e) {
                        $entries[] = $entry(self::REFUSED, $tool, 'check', $e->text());
                        continue;
                    } catch (LangFileException $e) {
                        $entries[] = $entry(self::REFUSED, $tool, 'file', $e->text());
                        continue;
                    }

                    // With no text in the tool there is nothing to lose; otherwise the tool's text must be the downloaded one.
                    $entries[] = $entry($tool === null || ($downloaded && $this->same($tool, $exported)) ? self::CHANGE : self::BOTH, $tool);
                }
            }
        }

        return [
            'entries' => $entries,
            'ignored' => $ignored,
            'columns' => array_values(array_diff(array_filter($upload['columns'] ?? [], 'is_string'), $known)),
        ];
    }

    /**
     * Save what an upload changes: every change, and of the texts both
     * sides changed the ones chosen as "mine". The cells are sorted again
     * first, so an edit made in the tool since the preview is never
     * overwritten: its row has become "both changed" with a new id, and has
     * no choice. Sorting and saving share the write lock, so no save in the
     * tool lands between the two. Every text is held to the translator
     * checks, also an admin's upload: someone else may have written the file.
     *
     * With $seen, a change is saved only when the person saw it: a cell
     * that was a conflict, or changed on both sides, when they looked can
     * have become a plain change since, and waits for a new look.
     *
     * @param  array<string, string>  $choices  Entry id => SheetPlan::MINE or ::TOOL.
     * @param  string[]|null  $seen  Ids of the entries the person was shown; null saves every change.
     * @return array{saved: int, conflicts: int, kept: int, unchosen: int, unseen: int, failed: array<int, array<string, string|null>>, plan: array}  kept: the tool's text was chosen; unchosen: no choice was made, so the tool's text stays; unseen: changes the person was not shown
     *
     * @throws LangFileException  The write lock could not be taken; nothing was saved.
     */
    public function apply(array $upload, array $choices = [], ?array $seen = null): array
    {
        return $this->lock->run(fn () => $this->save($this->make($upload), $choices, $seen === null ? null : array_flip($seen)));
    }

    /**
     * @param  array<string, string>  $choices
     * @param  array<string, mixed>|null  $seen  Keyed by entry id.
     */
    protected function save(array $plan, array $choices, ?array $seen): array
    {
        $result = ['saved' => 0, 'conflicts' => 0, 'kept' => 0, 'unchosen' => 0, 'unseen' => 0, 'failed' => [], 'plan' => $plan];

        $byFile = [];
        foreach ($plan['entries'] as $entry) {
            $choice = $choices[$entry['id']] ?? null;

            if ($entry['case'] === self::CHANGE && $seen !== null && !isset($seen[$entry['id']])) {
                $result['unseen']++;
            } elseif ($entry['case'] === self::CHANGE || ($entry['case'] === self::BOTH && $choice === self::MINE)) {
                $byFile[$entry['locale']][$entry['file']][$entry['key']] = $entry;
            } elseif ($entry['case'] === self::BOTH) {
                $result[$choice === self::TOOL ? 'kept' : 'unchosen']++;
            }
        }

        foreach ($byFile as $locale => $files) {
            foreach ($files as $file => $entries) {
                // One lang file's failed write must not hide what the others saved.
                try {
                    $statuses = $this->saver->saveMany((string) $locale, (string) $file, array_map(fn ($entry) => $entry['mine'], $entries), strict: true);
                } catch (LangFileException $e) {
                    foreach ($entries as $entry) {
                        $result['failed'][] = ['message' => $e->text()] + $entry;
                    }
                    continue;
                }

                foreach ($statuses as $status) {
                    $result[$status === Translation::STATUS_CONFLICT ? 'conflicts' : 'saved']++;
                }
            }
        }

        return $result;
    }

    /**
     * The tool's rows of a file's keys: key => language => [value, status]. A key is known when any language has a row for it and none is deleted.
     *
     * @param  string[]  $keys
     * @return array<string, array<string, array{value: string|null, status: string}>>
     */
    protected function rows(string $file, array $keys): array
    {
        $rows = [];
        foreach (array_chunk($keys, 500) as $chunk) {
            foreach (Translation::where('group', $file)->whereIn('key', $chunk)->toBase()->get(['key', 'locale', 'value', 'status']) as $row) {
                $rows[$row->key][$row->locale] = ['value' => $row->value, 'status' => $row->status];
            }

            // A deleted key is no key of the tool, also when the delete did not finish in every language.
            foreach (Translation::withDeleted()->whereIn('status', Translation::GONE)->where('group', $file)->whereIn('key', $chunk)->toBase()->pluck('key') as $key) {
                unset($rows[$key]);
            }
        }

        return $rows;
    }

    /**
     * @return array<string, string>  Dotted key => text in the lang file.
     *
     * @throws LangFileException
     */
    protected function fileTexts(string $locale, string $file): array
    {
        return $this->read[$locale . '|' . $file] ??= $this->files->read($locale, $file);
    }

    /**
     * Two texts are the same when only their line breaks differ: spreadsheet programs store those their own way.
     */
    protected function same(?string $a, ?string $b): bool
    {
        return SheetReader::clean((string) $a) === SheetReader::clean((string) $b);
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $cells  [file, key, language]
     * @return array<string, true>  "file|key|language" => true
     */
    protected function marks(array $cells): array
    {
        $marks = [];
        foreach ($cells as $cell) {
            if (is_array($cell) && count($cell) === 3) {
                $marks[implode('|', array_map('strval', $cell))] = true;
            }
        }

        return $marks;
    }

}
