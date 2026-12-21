<?php

namespace HighSolutions\TranslationManager\Audio;

use ZipArchive;

/**
 * A zip of audio files for a download, each file at its place in the
 * servers' folder layout.
 */
class Archive
{

    /** False where PHP has no zip extension: the pages then show no zip button. */
    public static function available(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Answers with the files as one zip, or 404 when there is nothing to
     * put in it.
     *
     * @param  array<string, string>  $files  Name in the zip => the file on this server.
     */
    public function download(array $files, string $name)
    {
        abort_unless(static::available() && $files, 404);

        $path = tempnam(sys_get_temp_dir(), 'tm-audio-');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            abort(500);
        }

        foreach ($files as $entry => $file) {
            $zip->addFile($file, $entry);
            // An mp3 does not get smaller, and a large folder should not take long.
            $zip->setCompressionName($entry, ZipArchive::CM_STORE);
        }
        $zip->close();

        // No file could be read: the library then writes no archive.
        clearstatcache(true, $path);
        if (!is_file($path) || filesize($path) === 0) {
            @unlink($path);
            abort(404);
        }

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

}
