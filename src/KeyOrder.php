<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Models\KeyPosition;
use HighSolutions\TranslationManager\Models\Translation;

/**
 * The order a file lists its keys in, the same for everyone.
 *
 * By default that is the natural order: by name, with numbers read as
 * numbers, so `task_2` comes before `task_10`. Admins can give a file's keys
 * another order by hand. That order lives only in the database: the lang
 * files keep their own key order, and nothing here waits for a commit or
 * reaches the change log. A file nobody has ordered has no rows. In an
 * ordered file a key without a place comes after the placed ones, so a key
 * that is added, or that a deploy brings, goes last without any code of its
 * own. A deleted key keeps its place for a restore.
 */
class KeyOrder
{

    public function __construct(protected WriteLock $lock)
    {
    }

    /**
     * The default order of two keys: as text, but a run of digits counts as one number.
     */
    public static function compare(string $a, string $b): int
    {
        return strnatcmp($a, $b);
    }

    /**
     * Put rows that are sorted by file and key in the order their files
     * list them: the keys an admin has placed first, in their saved order,
     * then the others in the default order. The files stay in their order.
     *
     * @param  iterable<object>  $rows  Each with a `group` and a `key`.
     * @return array<int, object>
     */
    public function sort(iterable $rows): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        // As strings: a file name like "404" must not reach the query as a number.
        $groups = array_values(array_unique(array_map(fn ($row) => (string) $row->group, $rows)));

        if ($groups === []) {
            return $rows;
        }

        $places = [];
        foreach (KeyPosition::whereIn('group', $groups)->toBase()->get(['group', 'key', 'position']) as $place) {
            $places[$place->group . '|' . $place->key] = (int) $place->position;
        }

        $files = array_flip($groups);
        $ranked = [];
        foreach ($rows as $row) {
            $ranked[] = [$files[(string) $row->group], $places[$row->group . '|' . $row->key] ?? PHP_INT_MAX, (string) $row->key, $row];
        }

        // A stable sort: keys that compare equal keep the order they came in.
        usort($ranked, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]] ?: self::compare($a[2], $b[2]));

        return array_column($ranked, 3);
    }

    /**
     * The number each key shows: its place in its file's order, from 1.
     * Counted over every key of the file, so a key has the same number for
     * everyone and on every page, also where only some of the keys show.
     * Deleted keys are not counted.
     *
     * @param  array<int, string|int>  $groups  The files.
     * @return array<string, int>  "file|key" => number
     */
    public function numbers(array $groups): array
    {
        // As strings: a file name like "404" must not reach the query as a number.
        $groups = array_values(array_unique(array_map('strval', $groups)));

        if ($groups === []) {
            return [];
        }

        $rows = Translation::query()->select('group', 'key')->distinct()->whereIn('group', $groups)
            ->orderBy('group')->orderBy('key')->toBase()->get();

        $numbers = [];
        $last = [];
        foreach ($this->sort($rows) as $row) {
            $last[$row->group] = ($last[$row->group] ?? 0) + 1;
            $numbers[$row->group . '|' . $row->key] = $last[$row->group];
        }

        return $numbers;
    }

    /**
     * True when someone has ordered the file's keys. The place of a key that
     * is gone doesn't count: it shows nowhere.
     */
    public function ordered(string $group): bool
    {
        return KeyPosition::where('group', $group)
            ->whereIn('key', Translation::query()->where('group', $group)->select('key'))
            ->exists();
    }

    /**
     * Move a key right after another key of its file, or before all of them
     * when $after is null. Every key of the file gets a place from this.
     *
     * Returns false when nothing was moved: one of the keys is not in the
     * file any more, as on a page that was opened before a delete.
     *
     * @throws \HighSolutions\TranslationManager\Files\LangFileException  The lock could not be taken.
     */
    public function move(string $group, string $key, ?string $after): bool
    {
        return $this->lock->run(function () use ($group, $key, $after) {
            $keys = fn ($query) => array_map('strval', $query->where('group', $group)->distinct()->orderBy('key')->pluck('key')->all());
            // In the default order, which is where keys without a place show on the page.
            $alive = $keys(Translation::query());
            usort($alive, self::compare(...));

            if ($key === $after || !in_array($key, $alive, true) || ($after !== null && !in_array($after, $alive, true))) {
                return false;
            }

            // Deleted keys stay where they are, out of sight; the places of keys that are gone for good are dropped.
            $known = array_flip(array_merge($alive, $keys(Translation::onlyDeleted())));
            $placed = array_values(array_filter(
                array_map('strval', KeyPosition::where('group', $group)->orderBy('position')->orderBy('key')->pluck('key')->all()),
                fn ($name) => isset($known[$name]),
            ));

            $sequence = array_values(array_diff(array_merge($placed, array_diff($alive, $placed)), [$key]));
            array_splice($sequence, $after === null ? 0 : array_search($after, $sequence, true) + 1, 0, [$key]);

            $rows = [];
            foreach ($sequence as $index => $name) {
                $rows[] = ['app' => config('translation-tool.app'), 'group' => $group, 'key' => $name, 'position' => $index + 1];
            }

            KeyPosition::resolveConnection(config('translation-tool.connection'))->transaction(function () use ($group, $rows) {
                KeyPosition::where('group', $group)->delete();

                foreach (array_chunk($rows, 500) as $chunk) {
                    KeyPosition::insert($chunk);
                }
            });

            return true;
        });
    }

    /**
     * Forget the file's order: its keys are listed in the default order again.
     *
     * @throws \HighSolutions\TranslationManager\Files\LangFileException  The lock could not be taken.
     */
    public function reset(string $group): void
    {
        $this->lock->run(fn () => KeyPosition::where('group', $group)->delete());
    }

}
