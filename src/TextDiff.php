<?php

namespace HighSolutions\TranslationManager;

/**
 * Two versions of a text as HTML, with what changed between them marked.
 *
 * The texts are compared word by word. A changed word is wrapped in
 * `<span class="tm-word">`; where a word changed only a little (a quote
 * mark, an ending), the changed letters are also wrapped in
 * `<span class="tm-char">`. Everything else is escaped text, so the result
 * is safe to print as it is.
 */
class TextDiff
{

    /** Most cells of one comparison table; longer texts are shown without marks. */
    const MAX_CELLS = 250000;

    /** Texts that share less than this part of their words are shown without marks. */
    const MIN_SHARED = 0.3;

    /** Longest run of changed words, in characters, that is compared letter by letter. */
    const MAX_RUN = 80;

    /**
     * The old and the new text as HTML.
     *
     * @return array{0: string, 1: string}
     */
    public static function marked(string $was, string $now): array
    {
        $old = preg_split('/(\s+)/u', $was, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $new = preg_split('/(\s+)/u', $now, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $steps = ($old === false || $new === false) ? null : self::steps($old, $new);

        // Marks all over two texts with little in common would say nothing.
        if ($steps === null || !self::alike($steps, $old, $new)) {
            return [self::plain($was), self::plain($now)];
        }

        $out = ['', ''];
        $gone = '';
        $come = '';

        foreach ($steps as [$op, $token]) {
            if ($op === '-') {
                $gone .= $token;
            } elseif ($op === '+') {
                $come .= $token;
            } else {
                self::flush($out, $gone, $come);
                $out[0] .= self::plain($token);
                $out[1] .= self::plain($token);
            }
        }
        self::flush($out, $gone, $come);

        return $out;
    }

    /**
     * Adds a run of changed words to both sides and empties it.
     */
    protected static function flush(array &$out, string &$gone, string &$come): void
    {
        $letters = null;

        if ($gone !== '' && $come !== '' && max(mb_strlen($gone), mb_strlen($come)) <= self::MAX_RUN) {
            $letters = self::steps(mb_str_split($gone), mb_str_split($come));
            $kept = count(array_filter($letters, fn ($step) => $step[0] === '='));

            // Letters are marked only in a word that mostly stayed the same.
            if ($kept < max(mb_strlen($gone), mb_strlen($come)) / 2) {
                $letters = null;
            }
        }

        if ($letters !== null) {
            $out[0] .= self::word(self::letters($letters, '-'));
            $out[1] .= self::word(self::letters($letters, '+'));
        } else {
            $out[0] .= $gone === '' ? '' : self::word(self::plain($gone));
            $out[1] .= $come === '' ? '' : self::word(self::plain($come));
        }

        $gone = '';
        $come = '';
    }

    /**
     * One side of a word compared letter by letter: `-` gives the old side, `+` the new.
     */
    protected static function letters(array $steps, string $side): string
    {
        $html = '';
        $changed = '';

        foreach ($steps as [$op, $letter]) {
            if ($op === $side) {
                $changed .= $letter;
            } elseif ($op === '=') {
                $html .= ($changed === '' ? '' : '<span class="tm-char">' . self::plain($changed) . '</span>') . self::plain($letter);
                $changed = '';
            }
        }

        return $html . ($changed === '' ? '' : '<span class="tm-char">' . self::plain($changed) . '</span>');
    }

    /**
     * The way from one list to the other: `=` kept, `-` only in the old list,
     * `+` only in the new one. Null when the lists are too long to compare.
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    protected static function steps(array $old, array $new): ?array
    {
        // What both lists start and end with needs no table.
        $head = 0;
        while (isset($old[$head], $new[$head]) && $old[$head] === $new[$head]) {
            $head++;
        }
        $tail = 0;
        while ($tail < count($old) - $head && $tail < count($new) - $head && $old[count($old) - 1 - $tail] === $new[count($new) - 1 - $tail]) {
            $tail++;
        }

        $a = array_slice($old, $head, count($old) - $head - $tail);
        $b = array_slice($new, $head, count($new) - $head - $tail);
        $n = count($a);
        $m = count($b);

        if ($n * $m > self::MAX_CELLS) {
            return null;
        }

        // The longest common subsequence, counted from the end of both lists.
        $table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $a[$i] === $b[$j] ? $table[$i + 1][$j + 1] + 1 : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $steps = array_map(fn ($token) => ['=', $token], array_slice($old, 0, $head));
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $steps[] = ['=', $a[$i]];
                $i++;
                $j++;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $steps[] = ['-', $a[$i++]];
            } else {
                $steps[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) {
            $steps[] = ['-', $a[$i++]];
        }
        while ($j < $m) {
            $steps[] = ['+', $b[$j++]];
        }

        return array_merge($steps, array_map(fn ($token) => ['=', $token], $tail ? array_slice($old, -$tail) : []));
    }

    /**
     * True when the texts share enough of their words. Spaces don't count: every text has them.
     */
    protected static function alike(array $steps, array $old, array $new): bool
    {
        $word = fn ($token) => preg_match('/\S/u', $token) === 1;
        $kept = count(array_filter($steps, fn ($step) => $step[0] === '=' && $word($step[1])));
        $most = max(count(array_filter($old, $word)), count(array_filter($new, $word)));

        return $most > 0 && $kept >= $most * self::MIN_SHARED;
    }

    protected static function word(string $html): string
    {
        return '<span class="tm-word">' . $html . '</span>';
    }

    /**
     * Escaped text; a line break in the text stays a line break on the page.
     */
    protected static function plain(string $text): string
    {
        return nl2br(e($text));
    }
}
