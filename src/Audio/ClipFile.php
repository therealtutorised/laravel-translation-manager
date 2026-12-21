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

    /**
     * True when the path can stand on a line of a file list and name an
     * entry of a zip: relative, forward slashes, no step up, one line.
     */
    public function isPlain(): bool
    {
        if ($this->path === '' || preg_match('#[\x00-\x1F\x7F\\\\]#', $this->path)) {
            return false;
        }

        foreach (explode('/', $this->path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

}
