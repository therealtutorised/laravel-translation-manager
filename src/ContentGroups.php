<?php

namespace HighSolutions\TranslationManager;

use Illuminate\Support\Str;

/**
 * Which content group a text belongs to, from the `content_groups` setting.
 */
class ContentGroups
{

    /**
     * @param  array<string, array{label?: string, files?: string[], keys?: array<string, string[]>}>  $groups
     */
    public function __construct(protected array $groups, protected ?string $default = null)
    {
    }

    /**
     * The content group of one key: a key list first, then the file, then the default.
     */
    public function of(string $file, string $key): ?string
    {
        foreach ($this->groups as $name => $group) {
            foreach ($group['keys'][$file] ?? [] as $pattern) {
                if (Str::is($pattern, $key)) {
                    return (string) $name;
                }
            }
        }

        return $this->ofFile($file);
    }

    /**
     * Every content group that has keys in this file.
     *
     * @return string[]
     */
    public function inFile(string $file): array
    {
        $names = [];

        foreach ($this->groups as $name => $group) {
            if (!empty($group['keys'][$file])) {
                $names[] = (string) $name;
            }
        }

        // Keys a list doesn't name stay with the file's own group.
        $names[] = $this->ofFile($file);

        return array_values(array_unique(array_filter($names, fn ($name) => $name !== null)));
    }

    /**
     * @return array<string, string>  Name => label.
     */
    public function labels(): array
    {
        $labels = [];

        foreach ($this->groups as $name => $group) {
            $labels[(string) $name] = $group['label'] ?? (string) $name;
        }

        if ($this->default !== null && !isset($labels[$this->default])) {
            $labels[$this->default] = $this->default;
        }

        return $labels;
    }

    /**
     * The group of a file's keys that no key list claims.
     */
    public function ofFile(string $file): ?string
    {
        foreach ($this->groups as $name => $group) {
            foreach ($group['files'] ?? [] as $pattern) {
                if (Str::is($pattern, $file)) {
                    return (string) $name;
                }
            }
        }

        return $this->default;
    }

}
