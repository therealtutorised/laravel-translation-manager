<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Audio\AudioSource;
use HighSolutions\TranslationManager\Audio\Clip;
use HighSolutions\TranslationManager\Audio\ClipFile;
use Illuminate\Http\UploadedFile;

/**
 * An application's audio clips for the tests: two folders, files kept in memory.
 */
class FakeAudio implements AudioSource
{

    /** @var array<string, string>  "clip|language" => the file's content. Static, so every request of a test sees the same files. */
    public static array $files = [];

    /** A folder on disk for copies of the files: a zip is made from real files. */
    public static string $root = '';

    /** What the application's own check of its "in no test" label says. */
    public static bool $stale = false;

    /** @var array<string, array{0: string, 1: string}>  Clip => the application's own label for it and the sentence that explains it. */
    public static array $kinds = [];

    public function folders(): array
    {
        return ['words' => 'Words', 'attic' => 'Attic'];
    }

    public function unreachableFolders(): array
    {
        return ['attic'];
    }

    public function reachabilityStale(): bool
    {
        return self::$stale;
    }

    public function clips(string $folder, array $locales): array
    {
        if ($folder === 'attic') {
            // Something plays "box", but nobody can get to it; "bell.mp3" is played by its name.
            $clips = [new Clip(id: 'box', label: 'Box', reachable: false), new Clip(id: 'bell.mp3', label: 'bell.mp3', fixed: true)];
            // "pre-lamp" is a version of a clip this folder does not have.
            $clips[] = new Clip(id: 'pre-lamp', label: 'Pre-lamp', versionOf: 'lamp');
            // "echo.mp3" is listed for its files alone: without one it is gone.
            if (array_filter($locales, fn ($locale) => isset(self::$files['echo.mp3|' . $locale]))) {
                $clips[] = $this->clip('echo.mp3', $locales);
            }

            return $clips;
        }

        if ($folder !== 'words') {
            return [];
        }

        // "pre-apple" is a version of "apple"; nothing plays "old", but its version "pre-old" is played.
        return [
            $this->clip('apple', $locales),
            $this->clip('pre-apple', $locales, 'apple'),
            $this->clip('pear', $locales),
            $this->clip('old', $locales, null, false),
            $this->clip('pre-old', $locales, 'old'),
            // A clip of a lang key: the application gives a text of its own too.
            new Clip(id: 'title', label: 'Title', file: 'teacher', key: 'title', texts: array_fill_keys($locales, 'Text from the application')),
        ];
    }

    public function forKeys(string $file, array $keys, array $locales): array
    {
        // Only the key "title" of the file "teacher" has a clip.
        return $file === 'teacher' && in_array('title', $keys, true) ? ['title' => ['words', $this->clip('title', $locales)]] : [];
    }

    public function put(string $folder, string $clip, string $locale, UploadedFile $file): void
    {
        self::$files[$clip . '|' . $locale] = $file->get();
    }

    public function delete(string $folder, string $clip, string $locale): void
    {
        unset(self::$files[$clip . '|' . $locale]);
    }

    public function path(string $folder, string $clip, string $locale): ?ClipFile
    {
        // A mistake of the application: the place of "old" steps out of the files' folder.
        $path = $clip === 'old' ? "../{$clip}.mp3" : "{$folder}/{$locale}/{$clip}.mp3";
        $local = self::$root . '/' . $path;

        // The copy on disk follows the file in memory.
        if (isset(self::$files[$clip . '|' . $locale])) {
            is_dir(dirname($local)) || mkdir(dirname($local), 0777, true);
            file_put_contents($local, self::$files[$clip . '|' . $locale]);
        } elseif (is_file($local)) {
            unlink($local);
        }

        return new ClipFile($path, $local);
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
            // This application expects a file in Finnish and English of every clip that has one in any language.
            missing: $used && array_filter(['fi', 'en', 'de'], $has) ? array_values(array_filter(['fi', 'en'], fn ($locale) => !$has($locale))) : [],
            kind: self::$kinds[$id][0] ?? null,
            kindTitle: self::$kinds[$id][1] ?? null,
        );
    }

}
