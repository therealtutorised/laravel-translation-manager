<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Finds the texts a grid shows: one file, or a search across all files, with
 * the filters of the page. Only keys the signed-in user may see are returned.
 */
class Finder
{

    /** Keys a search across all files shows at most. */
    const LIMIT = 200;

    /** The `in` filter for keys that no content group claims. */
    const NO_GROUP = '-';

    public function __construct(
        protected Access $access,
        protected ContentGroups $contentGroups,
        protected LangFiles $files,
        protected KeyOrder $order,
    ) {
    }

    /**
     * The filters of a grid from the query string.
     *
     * @return array{q: string, status: ?string, missing: bool, ai: bool, notes: bool, by: ?int, in: ?string}
     */
    public function filters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in([Translation::STATUS_SAVED, Translation::STATUS_PUBLISHED, Translation::STATUS_CONFLICT])],
            'missing' => ['nullable', 'boolean'],
            'ai' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'boolean'],
            'by' => ['nullable', 'string', 'regex:' . Actor::KEY_PATTERN],
            'in' => ['nullable', Rule::in([...array_map('strval', array_keys($this->contentGroups->labels())), self::NO_GROUP])],
        ], ['q.max' => trans('translation-tool::panel.filters.long')] + self::messages());

        return [
            'q' => trim((string) ($data['q'] ?? '')),
            'status' => $data['status'] ?? null,
            'missing' => (bool) ($data['missing'] ?? false),
            'ai' => (bool) ($data['ai'] ?? false),
            'notes' => (bool) ($data['notes'] ?? false),
            'by' => $data['by'] ?? null,
            'in' => $data['in'] ?? null,
        ];
    }

    /**
     * One text for every filter value the pages' own forms can't send.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return array_fill_keys(['string', 'in', 'boolean', 'regex', 'integer', 'min', 'max'], trans('translation-tool::panel.filters.invalid'));
    }

    /**
     * True when the filters narrow anything down.
     */
    public function filtering(array $filters): bool
    {
        return $filters['q'] !== '' || $filters['status'] || $filters['missing'] || !empty($filters['ai']) || !empty($filters['notes']) || $filters['by'] || $filters['in'];
    }

    /**
     * The rows to show, sorted by file, and in a file by the order an admin
     * saved for its keys, or in the natural order of their names (KeyOrder).
     *
     * @param  string[]  $locales  The languages shown.
     * @param  string[]  $all  Every language the person may see: a key in any of them is listed.
     * @param  string|null  $file  One file, or null to search all files.
     * @param  int|null  $limit  Keys shown at most; null for all.
     * @return array{rows: array<string, array<string, array<string, Translation>>>, more: bool}  rows: file => key => locale => row
     */
    public function find(array $locales, array $all, array $filters, ?string $file = null, ?int $limit = null): array
    {
        // One more than shown tells whether there are more.
        $pairs = $this->pairs($locales, $all, $filters, $file, $limit === null ? null : $limit + 1);

        $more = $limit !== null && count($pairs) > $limit;
        if ($limit !== null) {
            $pairs = array_slice($pairs, 0, $limit);
        }

        return ['rows' => $this->rows($pairs, $locales), 'more' => $more];
    }

    /**
     * The text of every key that matches, as plain strings and without a
     * limit: for a download, which reads thousands of texts and needs
     * nothing else of a row. The same keys as find() would list.
     *
     * @return array<string, array<string, array<string, string|null>>>  file => key => locale => text
     */
    public function texts(array $locales, array $all, array $filters, ?string $file = null): array
    {
        $texts = [];
        $keys = [];
        foreach ($this->pairs($locales, $all, $filters, $file) as [$group, $key]) {
            $texts[$group][$key] = [];
            $keys[$group][] = $key;
        }

        foreach ($keys as $group => $list) {
            foreach (array_chunk($list, 500) as $chunk) {
                // As a string: PHP turns a file name like "404" into a number, which MySQL would also match with "404x".
                $found = Translation::where('group', (string) $group)->whereIn('key', $chunk)->whereIn('locale', $locales)->toBase()->get(['key', 'locale', 'value']);
                foreach ($found as $row) {
                    $texts[$group][$row->key][$row->locale] = $row->value;
                }
            }
        }

        return $texts;
    }

    /**
     * How many keys match, without reading their texts.
     */
    public function count(array $locales, array $all, array $filters, ?string $file = null): int
    {
        return count($this->pairs($locales, $all, $filters, $file, null, false));
    }

    /**
     * The file and key of each text that matches, in order, up to $limit.
     * A key is listed when any language the person may see has it, so a
     * hidden language hides no key. The filters on texts look at the shown
     * languages only. With $ordered false the keys of a file come by name:
     * enough for counting them.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function pairs(array $locales, array $all, array $filters, ?string $file, ?int $limit = null, bool $ordered = true): array
    {
        $query = Translation::query()->select('group', 'key')->distinct()->whereIn('locale', $all);
        $this->scope($query, $file);

        if ($filters['status']) {
            $query->where('status', $filters['status'])->whereIn('locale', $locales);
        }

        if ($filters['by']) {
            [$type, $id] = Actor::splitKey($filters['by']);
            $query->where('changed_by_type', $type)->where('changed_by', $id)->whereIn('locale', $locales);
        }

        // Machine translations nobody has confirmed yet, in the shown languages the user edits.
        if (!empty($filters['ai'])) {
            $query->where('ai', true)->whereIn('locale', $this->edited($locales));
        }

        // Keys with a note the person can read: on the key, or on its text in a shown language.
        if (!empty($filters['notes'])) {
            app(Notes::class)->onlyNoted($query, $locales);
        }

        if ($filters['q'] !== '') {
            $this->search($query, $filters['q'], $locales);
        }

        // No limit here: the access check below drops keys, so a limit in SQL could hide allowed ones.
        $rows = $query->orderBy('group')->orderBy('key')->toBase()->get();
        if ($ordered) {
            $rows = $this->order->sort($rows);
        }
        $missing = $filters['missing'] ? $this->missing($locales, $file) : null;

        $pairs = [];
        foreach ($rows as $row) {
            $group = (string) $row->group;
            $key = (string) $row->key;

            if ($missing !== null && !isset($missing[$group . '|' . $key])) {
                continue;
            }

            if ($filters['in'] && $this->contentGroups->of($group, $key) !== ($filters['in'] === self::NO_GROUP ? null : $filters['in'])) {
                continue;
            }

            if ($this->access->canUseKey($group, $key)) {
                $pairs[] = [$group, $key];

                if ($limit !== null && count($pairs) >= $limit) {
                    break;
                }
            }
        }

        return $pairs;
    }

    protected function scope($query, ?string $file): void
    {
        if ($file !== null) {
            $query->where('group', $file);
        } elseif ($excluded = config('translation-tool.exclude_groups')) {
            $query->whereNotIn('group', $excluded);
        }
    }

    /**
     * The shown languages the user edits: all of them for an admin.
     *
     * @param  string[]  $locales
     * @return string[]
     */
    protected function edited(array $locales): array
    {
        return $this->access->isAdmin() ? $locales : array_values(array_intersect($locales, $this->access->grant()?->locales ?? []));
    }

    /**
     * A key or a text in a shown language that holds the words, or the full key as a page shows it ("file.key").
     */
    protected function search($query, string $q, array $locales): void
    {
        $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
        $key = $query->getQuery()->getGrammar()->wrap('key');

        $query->where(function ($query) use ($q, $like, $key, $locales) {
            $query->whereRaw("LOWER({$key}) LIKE ?", [$like])
                ->orWhere(fn ($query) => $query->where('value', 'like', $like)->whereIn('locale', $locales));

            if (str_contains($q, '.')) {
                [$group, $rest] = explode('.', $q, 2);
                $query->orWhere(fn ($query) => $query->where('group', $group)->where('key', 'like', addcslashes($rest, '%_\\') . '%'));
            }
        });
    }

    /**
     * Keys without a text in one of the languages the user edits.
     *
     * @return array<string, true>  "file|key" => true
     */
    protected function missing(array $locales, ?string $file): array
    {
        $targets = $this->edited($locales);
        if ($targets === []) {
            return [];
        }

        // Counted over every row of the key, so a language with no row at all counts as missing too.
        $placeholders = implode(', ', array_fill(0, count($targets), '?'));
        $query = Translation::query()->select('group', 'key')
            ->groupBy('group', 'key')
            ->havingRaw("SUM(CASE WHEN locale IN ({$placeholders}) AND value IS NOT NULL THEN 1 ELSE 0 END) < ?", [...$targets, count($targets)]);
        $this->scope($query, $file);

        $missing = [];
        foreach ($query->toBase()->get() as $row) {
            $missing[$row->group . '|' . $row->key] = true;
        }

        return $missing;
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $pairs
     * @return array<string, array<string, array<string, Translation>>>
     */
    protected function rows(array $pairs, array $locales): array
    {
        $keys = [];
        foreach ($pairs as [$group, $key]) {
            $keys[$group][] = $key;
        }

        $rows = [];
        foreach ($pairs as [$group, $key]) {
            $rows[$group][$key] = [];
        }

        foreach ($keys as $group => $list) {
            foreach (array_chunk($list, 500) as $chunk) {
                $found = Translation::where('group', $group)->whereIn('key', $chunk)->whereIn('locale', $locales)->get();
                foreach ($found as $row) {
                    $rows[$group][$row->key][$row->locale] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * The rows' keys that have a text in a language, for one the rows don't
     * hold: the source language, when its column is hidden.
     *
     * @param  array<string, array<string, mixed>>  $rows  file => key => cells
     * @return array<string, true>  "file|key" => true
     */
    public function withText(array $rows, string $locale): array
    {
        $found = [];
        foreach ($rows as $group => $keys) {
            foreach (array_chunk(array_map('strval', array_keys($keys)), 500) as $chunk) {
                $texts = Translation::where('group', $group)->whereIn('key', $chunk)->where('locale', $locale)->whereNotNull('value')->toBase()->get(['key', 'value']);
                foreach ($texts as $row) {
                    if (trim((string) $row->value) !== '') {
                        $found[$group . '|' . $row->key] = true;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * The lang file's text of every conflict in the rows, for showing both texts.
     *
     * @return array<string, string|null>  "locale|file|key" => text in the file
     */
    public function conflictTexts(array $rows): array
    {
        $texts = [];
        $files = [];

        foreach ($rows as $group => $keys) {
            foreach ($keys as $key => $cells) {
                foreach ($cells as $locale => $row) {
                    if ($row->status === Translation::STATUS_CONFLICT) {
                        $files[$locale . '|' . $group] ??= $this->files->read($locale, $group);
                        $texts[$locale . '|' . $group . '|' . $key] = $files[$locale . '|' . $group][$key] ?? null;
                    }
                }
            }
        }

        return $texts;
    }

    /**
     * People who changed texts, for the "edited by" filter.
     *
     * @return array<string, string>  Person key (Actor::key) => name
     */
    public function editors(?string $file = null): array
    {
        $query = Translation::query()->select('changed_by', 'changed_by_type', 'changed_by_name')->whereNotNull('changed_by')->distinct();
        $this->scope($query, $file);

        $editors = [];
        foreach ($query->toBase()->get() as $row) {
            $editors[Actor::key($row->changed_by_type, (int) $row->changed_by)] = (string) ($row->changed_by_name ?? '#' . $row->changed_by);
        }
        asort($editors);

        return $editors;
    }

}
