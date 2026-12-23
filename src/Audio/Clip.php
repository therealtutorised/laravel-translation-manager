<?php

namespace HighSolutions\TranslationManager\Audio;

/**
 * One audio clip of a folder: what it is called and where its files are, per
 * language. An application's AudioSource makes these.
 */
final class Clip
{

    /**
     * @param  string  $id  The clip's id inside its folder, at most 255 characters.
     * @param  string  $label  The name people see.
     * @param  array<string, string>  $urls  Language => address of the file, only for languages that have one. The address must change when the file changes (an ending like ?v=<time of the change> does it), or browsers keep playing the old file.
     * @param  string|null  $versionOf  The id of the clip this one is a version of: it is listed under that clip.
     * @param  bool  $used  False when nothing in the application plays the clip.
     * @param  string|null  $file  The lang file of the text the clip says, when a text has one.
     * @param  string|null  $key  That text's key.
     * @param  array<string, string>  $texts  Language => what the clip says, for texts that are not in a lang file. Shown, never edited.
     * @param  string[]  $differs  The languages in which this version's file is not the same as that of the clip it is a version of.
     * @param  bool  $reachable  False when something plays the clip, but nobody can get to what plays it: the page then says the clip is in no test. Only read for a clip that is used.
     * @param  string[]  $missing  The languages in which the clip ought to have a file and has none: the page marks those cells. The application decides where a file is expected; an empty cell that is not named here is shown as plainly empty.
     * @param  bool  $fixed  True for a file that nothing in the application's data names: if something plays it, it does so by a name written in the code. The page says so, since whether such a file is in use can't be read from the data.
     * @param  string|null  $kind  What the application calls a clip of this sort, in a word or two, in the language of the page: the page shows it as a label beside the name. Mostly for a version, to say whose recording it is. A version without one is labelled "Version".
     * @param  string|null  $kindTitle  A sentence that explains the label, shown when the pointer is on it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly array $urls = [],
        public readonly ?string $versionOf = null,
        public readonly bool $used = true,
        public readonly ?string $file = null,
        public readonly ?string $key = null,
        public readonly array $texts = [],
        public readonly array $differs = [],
        public readonly bool $reachable = true,
        public readonly array $missing = [],
        public readonly bool $fixed = false,
        public readonly ?string $kind = null,
        public readonly ?string $kindTitle = null,
    ) {
    }

}
