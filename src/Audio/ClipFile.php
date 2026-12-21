<?php

namespace HighSolutions\TranslationManager\Audio;

/**
 * Where the file of one clip in one language is.
 */
final class ClipFile
{

    /**
     * @param  string  $path   The file's place as every server lays the files out: relative to the folder the files are moved from, with forward slashes.
     * @param  string  $local  The file on this server, whether or not it is there now.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $local,
    ) {
    }

}
