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
    ) {
    }

    /**
     * The filters of a grid from the query string.
     *
     * @return array{q: string, status: ?string, missing: bool, ai: bool, by: ?int, in: ?string}
     */
    public function filters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in([Translation::STATUS_SAVED, Translation::STATUS_PUBLISHED, Translation::STATUS_CONFLICT])],
            'missing' => ['nullable', 'boolean'],
            'ai' => ['nullable', 'boolean'],
            'by' => ['nullable', 'string', 'regex:' . Actor::KEY_PATTERN],
            'in' => ['nullable', Rule::in([...array_map('strval', array_keys($this->contentGroups->labels())), self::NO_GROUP])],
        ], ['q.max' => trans('translation-tool::panel.filters.long')] + self::messages());

        return [
            'q' => trim((string) ($data['q'] ?? '')),
            'status' => $data['status'] ?? null,
            'missing' => (bool) ($data['missing'] ?? false),
            'ai' => (bool) ($data['ai'] ?? false),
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
        return $filters['q'] !== '' || $filters['status'] || $filters['missing'] || !empty($filters['ai']) || $filters['by'] || $filters['in'];
    }

    /**
     * The rows to show, sorted by file and key.
     *
     * @param  string[]  $locales  The languages shown.
     * @param  string|null  $file  One file, or null to search all files.
     * @param  int|null  $limit  Keys shown at most; null for all.
     * @return array{rows: array<string, array<string, array<string, Translation>>>, more: bool}  rows: file => key => locale => row
     */
    public function find(array $locales, array $filters, ?string $file = null, ?int $limit = null): array
    {
        // One more than shown tells whether there are more.
        $pairs = $this->pairs($locales, $filters, $file, $limit === null ? null : $limit + 1);

        $more = $limit !== null && count($pairs) > $limit;
        if ($limit !== null) {
            $pairs = array_slice($pairs, 0, $limit);
        }

        return ['rows' => $this->rows($pairs, $locales), 'more' => $more];
    }

    /**
     * How many keys match, without reading their texts.
     */
    public function count(array $locales, array $filters, ?string $file = null): int
    {
        return count($this->pairs($locales, $filters, $file));
    }

    /**
     * The file and key of each text that matches, in order, up to $limit.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function pairs(array $locales, array $filters, ?string $file, ?int $limit = null): array
    {
        $query = Translation::query()->select('group', 'key')->distinct()->whereIn('locale', $locales);
        $this->scope($query, $file);

        if ($filters['status']) {
            $query->where('status', $filters['status']);
        }

        if ($filters['by']) {
            [$type, $id] = Actor::splitKey($filters['by']);
            $query->where('changed_by_type', $type)->where('changed_by', $id);
        }

        // Machine translations nobody has confirmed yet, in the languages the user edits.
        if (!empty($filters['ai'])) {
            $query->where('ai', true)->whereIn('locale', $this->access->isAdmin() ? $locales : ($this->access->grant()?->locales ?? []));
        }

        if ($filters['q'] !== '') {
            $this->search($query, $filters['q']);
        }

        // No limit here: the access check below drops keys, so a limit in SQL could hide allowed ones.
        $rows = $query->orderBy('group')->orderBy('key')->toBase()->get();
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
     * A key or a text that holds the words, or the full key as a page shows it ("file.key").
     */
    protected function search($query, string $q): void
    {
        $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
        $key = $query->getQuery()->getGrammar()->wrap('key');

        $query->where(function ($query) use ($q, $like, $key) {
            $query->whereRaw("LOWER({$key}) LIKE ?", [$like])->orWhere('value', 'like', $like);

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
        $targets = $this->access->isAdmin() ? $locales : array_values(array_intersect($locales, $this->access->grant()?->locales ?? []));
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
