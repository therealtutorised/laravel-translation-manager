<?php

namespace HighSolutions\TranslationManager\Find;

use HighSolutions\TranslationManager\ContentGroups;

/**
 * Adds key codes to texts in find mode, leaving out the content groups the
 * application has set aside: texts it cuts into letters or compares would
 * break with a code in them.
 */
class Marker
{

    /** @var array<string, bool>  By lang file: true when none of its keys can be in a skipped group. */
    protected array $clear = [];

    /** @var array<string, bool> */
    protected array $skipped = [];

    /**
     * @param  string[]  $skip  Content group names.
     */
    public function __construct(protected ContentGroups $groups, protected array $skip = [])
    {
    }

    /**
     * @param  bool  $keys  Show the key in place of the text.
     */
    public function mark(string $text, string $fullKey, bool $keys = false): string
    {
        // An empty text stays empty: pages hide a part whose text is empty.
        if ($this->skips($fullKey) || (!$keys && trim($text) === '')) {
            return $text;
        }

        return KeyCode::add($keys ? $fullKey : $text, $fullKey);
    }

    /**
     * @param  array<string, string>  $texts  Full key => text.
     * @return array<string, string>
     */
    public function markAll(array $texts, bool $keys = false): array
    {
        foreach ($texts as $fullKey => $text) {
            if (is_string($text)) {
                $texts[$fullKey] = $this->mark($text, (string) $fullKey, $keys);
            }
        }

        return $texts;
    }

    public function skips(string $fullKey): bool
    {
        if ($this->skip === []) {
            return false;
        }

        [$file, $key] = array_pad(explode('.', $fullKey, 2), 2, '');

        // Most files sit in one content group, so their keys need no pattern matching.
        $this->clear[$file] ??= array_intersect($this->groups->inFile($file), $this->skip) === [];
        if ($this->clear[$file]) {
            return false;
        }

        return $this->skipped[$fullKey] ??= in_array($this->groups->of($file, $key), $this->skip, true);
    }

}
