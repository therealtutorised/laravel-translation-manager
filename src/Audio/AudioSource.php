<?php

namespace HighSolutions\TranslationManager\Audio;

use Illuminate\Http\UploadedFile;

/**
 * The application's audio clips, for the audio page. The package knows
 * nothing about where the files are: the application names a class of this
 * kind in the `audio.source` setting, and that class lists the clips and
 * writes the files.
 *
 * Clips are grouped into folders. A folder and a clip are known by ids the
 * application makes up; the package only passes them back. A folder's id is
 * at most 90 characters and a clip's 255, since the change log stores them.
 * An id that `folders()` or `clips()` did not list must be refused.
 */
interface AudioSource
{

    /**
     * The folders, in the order the page lists them.
     *
     * @return array<string, string>  Folder id => the name people see.
     */
    public function folders(): array;

    /**
     * The folders in which nobody can get to any clip: the folder menu says
     * of these that they are in no test. A folder with one clip that can be
     * reached is not among them.
     *
     * @return string[]  Folder ids.
     */
    public function unreachableFolders(): array;

    /**
     * True when the application can no longer vouch for what it says about
     * which clips nobody can get to. An application follows a rule of its
     * own code there, and can tell when that code has changed since the
     * rule was last looked at. The audio page then warns admins that the
     * "in no test" label may be wrong. An application without such a check
     * answers false.
     */
    public function reachabilityStale(): bool;

    /**
     * Every clip of one folder, also those that have no file yet.
     *
     * @param  string[]  $locales  The languages the page shows.
     * @return Clip[]
     */
    public function clips(string $folder, array $locales): array;

    /**
     * The clips of the keys of one lang file, for the buttons beside the
     * texts. Asked once per file a page shows, with the keys on the page.
     * A key that has no clip is left out.
     *
     * @param  string[]  $keys
     * @param  string[]  $locales  The languages the page shows.
     * @return array<string, array{0: string, 1: Clip}>  Key => the id of the clip's folder, and the clip.
     */
    public function forKeys(string $file, array $keys, array $locales): array;

    /**
     * Save a clip's file in one language, over the old one if there is one.
     * The upload must be copied, not moved: the same upload may be put to
     * several clips.
     */
    public function put(string $folder, string $clip, string $locale, UploadedFile $file): void;

    /**
     * Remove a clip's file in one language. A file that is not there is no error.
     */
    public function delete(string $folder, string $clip, string $locale): void;

    /**
     * Where a clip's file is in one language, for the list of files that
     * wait to be moved to another server. Asked also for a file that is
     * deleted and for a clip or folder the lists no longer hold, so the
     * answer must not depend on the file being there. Null when the
     * application cannot name the place.
     */
    public function path(string $folder, string $clip, string $locale): ?ClipFile;

}
