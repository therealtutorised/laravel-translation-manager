<?php

namespace HighSolutions\TranslationManager\Find;

use HighSolutions\TranslationManager\ContentGroups;
use HighSolutions\TranslationManager\Files\LangFiles;
use Illuminate\Support\Str;

/**
 * Adds key codes to texts in find mode, leaving out the content groups the
 * application has set aside: texts it cuts into letters or compares would
 * break with a code in them. Keys the application lists from those groups
 * get their codes all the same: texts it only shows, like a button.
 */
class Marker
{

    /** Laravel's validator tells a missing message by getting the key itself back. */
    const PLAIN_WHEN_MISSING = ['validation'];

    /** @var array<string, bool>  By lang file: true when none of its keys can be in a skipped group. */
    protected array $clear = [];

    /** @var array<string, bool> */
    protected array $skipped = [];

    /** @var bool  False on a path where the skipped groups get codes after all. */
    protected bool $skipping = true;

    /** @var array<string, true>|null  The lang files' names. */
    protected ?array $files = null;

    /**
     * @param  string[]  $skip  Content group names.
     * @param  array<string, string[]>  $keep  By lang file: key patterns that get codes although their group is skipped.
     */
    public function __construct(protected ContentGroups $groups, protected LangFiles $langFiles, protected array $skip = [], protected array $keep = [])
    {
    }

    /**
     * Whether the skipped content groups are left out for this request.
     */
    public function skipping(bool $on): void
    {
        $this->skipping = $on;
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

    /**
     * A key with no text in the page's language is shown as itself. It gets
     * its code too, so the missing text can be opened and written. Only keys
     * of the application's own lang files: anything else is not a key the
     * tool could open.
     */
    public function missing(string $fullKey): string
    {
        [$file, $key] = array_pad(explode('.', $fullKey, 2), 2, '');

        if ($key === '' || in_array($file, self::PLAIN_WHEN_MISSING, true) || $this->skips($fullKey)) {
            return $fullKey;
        }

        $this->files ??= array_fill_keys($this->langFiles->groups(), true);

        return isset($this->files[$file]) ? $fullKey . KeyCode::of($fullKey) : $fullKey;
    }

    /**
     * For an application that sends its texts to the browser as one list:
     * the keys that have no text in it are added, each as itself with its code.
     *
     * @param  array<string, string>  $texts  Full key => text.
     * @param  string[]  $fullKeys  Every key the application has, in any language.
     * @return array<string, string>
     */
    public function addMissing(array $texts, array $fullKeys): array
    {
        foreach ($fullKeys as $fullKey) {
            if (!array_key_exists($fullKey, $texts) && ($marked = $this->missing((string) $fullKey)) !== $fullKey) {
                $texts[$fullKey] = $marked;
            }
        }

        return $texts;
    }

    public function skips(string $fullKey): bool
    {
        if (!$this->skipping || $this->skip === []) {
            return false;
        }

        [$file, $key] = array_pad(explode('.', $fullKey, 2), 2, '');

        // Most files sit in one content group, so their keys need no pattern matching.
        $this->clear[$file] ??= array_intersect($this->groups->inFile($file), $this->skip) === [];
        if ($this->clear[$file]) {
            return false;
        }

        return $this->skipped[$fullKey] ??= in_array($this->groups->of($file, $key), $this->skip, true) && !$this->kept($file, $key);
    }

    /**
     * Whether the application lists this key as one that is only shown.
     */
    protected function kept(string $file, string $key): bool
    {
        return isset($this->keep[$file]) && Str::is((array) $this->keep[$file], $key);
    }

}
