<?php

namespace HighSolutions\TranslationManager\Audio;

use HighSolutions\TranslationManager\Models\Change;

/**
 * One audio file that waits to be moved: the last thing a person did to it
 * in the tool, and what is on this server now.
 */
final class WaitingFile
{

    /** The file is here: it is copied to the other server. */
    const CHANGED = 'changed';
    /** The file was deleted and is not here: it is removed from the other server by hand. */
    const DELETED = 'deleted';
    /** A file was put here but is gone again: there is nothing to copy. */
    const MISSING = 'missing';
    /** The application cannot name the file's place. */
    const UNKNOWN = 'unknown';

    /**
     * @param  Change  $change  The newest line of the change log about this file.
     * @param  string  $folder  The folder's id.
     * @param  string|null  $path  The file's place as the servers lay the files out, or null when the application cannot name it.
     * @param  string|null  $local  The file on this server.
     */
    public function __construct(
        public readonly Change $change,
        public readonly string $folder,
        public readonly string $kind,
        public readonly ?string $path = null,
        public readonly ?string $local = null,
    ) {
    }

    /** True when the tool's last line is a delete, but a file is here again. */
    public function isBack(): bool
    {
        return $this->kind === self::CHANGED && $this->change->action === Change::ACTION_AUDIO_DELETE;
    }

}
