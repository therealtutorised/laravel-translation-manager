<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Audio\AudioSource;
use HighSolutions\TranslationManager\Audio\Clip;
use Illuminate\Http\UploadedFile;

/**
 * An application's audio clips for the tests: one folder, files kept in memory.
 */
class FakeAudio implements AudioSource
{

    /** @var array<string, string>  "clip|language" => the file's content. Static, so every request of a test sees the same files. */
    public static array $files = [];

    public function folders(): array
    {
        return ['words' => 'Words'];
    }

    public function clips(string $folder, array $locales): array
    {
        if ($folder !== 'words') {
            return [];
        }

        // "pre-apple" is a version of "apple"; nothing plays "old".
        return [
            $this->clip('apple', $locales),
            $this->clip('pre-apple', $locales, 'apple'),
            $this->clip('pear', $locales),
            $this->clip('old', $locales, null, false),
            // A clip of a lang key: the application gives a text of its own too.
            new Clip(id: 'title', label: 'Title', file: 'teacher', key: 'title', texts: array_fill_keys($locales, 'Text from the application')),
        ];
    }

    public function put(string $folder, string $clip, string $locale, UploadedFile $file): void
    {
        self::$files[$clip . '|' . $locale] = $file->get();
    }

    public function delete(string $folder, string $clip, string $locale): void
    {
        unset(self::$files[$clip . '|' . $locale]);
    }

    protected function clip(string $id, array $locales, ?string $versionOf = null, bool $used = true): Clip
    {
        $has = fn ($locale) => isset(self::$files[$id . '|' . $locale]);
        $differs = fn ($locale) => (self::$files[$id . '|' . $locale] ?? null) !== (self::$files[$versionOf . '|' . $locale] ?? null);

        return new Clip(
            id: $id,
            label: ucfirst($id),
            urls: array_combine($with = array_values(array_filter($locales, $has)), array_map(fn ($locale) => "/clips/{$id}-{$locale}.mp3", $with)),
            versionOf: $versionOf,
            used: $used,
            differs: $versionOf === null ? [] : array_values(array_filter($locales, $differs)),
        );
    }

}
