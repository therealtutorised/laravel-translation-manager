<?php

namespace HighSolutions\TranslationManager\Audio;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Service;

/**
 * The audio clips of the keys a page shows, for the buttons in its cells.
 * Empty where audio is off, and for a person who may not open the audio
 * page: the cells then show no sign of audio.
 */
class KeyClips
{

    public function __construct(protected Access $access)
    {
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $keys  [file, key] pairs.
     * @param  string[]  $locales  The languages the page shows.
     * @return array<string, array<string, array{0: string, 1: Clip}>>  File => key => the folder's id and the clip.
     */
    public function of(array $keys, array $locales): array
    {
        if (!$keys || !Service::audioEnabled() || !$this->access->hasAudio()) {
            return [];
        }

        $byFile = [];
        foreach ($keys as [$file, $key]) {
            $byFile[(string) $file][(string) $key] = true;
        }

        $source = app(AudioSource::class);
        $clips = [];

        foreach ($byFile as $file => $wanted) {
            $found = $source->forKeys((string) $file, array_map('strval', array_keys($wanted)), $locales);

            if ($found) {
                $clips[$file] = $found;
            }
        }

        return $clips;
    }

    /**
     * What the person may do to a clip beside playing it, per language:
     * "c" for change and "d" for delete, as the cells carry it.
     *
     * @param  string[]  $locales
     * @return array<string, string>
     */
    public function rights(array $locales): array
    {
        $delete = $this->access->canDeleteAudio() ? 'd' : '';
        $rights = [];

        foreach ($locales as $locale) {
            $rights[$locale] = ($this->access->canChangeAudio($locale) ? 'c' : '') . $delete;
        }

        return $rights;
    }

}
