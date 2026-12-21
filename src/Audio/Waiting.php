<?php

namespace HighSolutions\TranslationManager\Audio;

use HighSolutions\TranslationManager\Actor;
use HighSolutions\TranslationManager\Models\Change;

/**
 * The audio files changed or deleted in the tool since the files were last
 * moved to the other server. The list is read from the change log: the
 * newest line of each file after the last "moved" mark.
 */
class Waiting
{

    public function __construct(protected AudioSource $source)
    {
    }

    /**
     * The last "moved" mark, or null when nobody has marked a move yet.
     */
    public function lastMark(): ?Change
    {
        return Change::where('action', Change::ACTION_AUDIO_MOVED)->orderByDesc('id')->first();
    }

    /**
     * The newest line of each waiting file, by folder, language and clip.
     *
     * @param  int|null  $upTo  Leave out lines newer than this one.
     * @return Change[]
     */
    public function lines(?int $upTo = null): array
    {
        $latest = [];
        $query = Change::whereIn('action', [Change::ACTION_AUDIO, Change::ACTION_AUDIO_DELETE])
            ->where('id', '>', (int) $this->lastMark()?->key)
            ->when($upTo !== null, fn ($query) => $query->where('id', '<=', $upTo))
            ->orderBy('id');

        // A later line of the same file takes the place of an earlier one.
        foreach ($query->get() as $change) {
            $latest[$change->group . "\n" . $change->locale . "\n" . $change->key] = $change;
        }

        ksort($latest, SORT_STRING);

        return array_values($latest);
    }

    /**
     * The waiting files, each with its place and what is on this server now.
     *
     * @return WaitingFile[]
     */
    public function files(): array
    {
        return array_map(function (Change $change) {
            $folder = (string) $change->audioFolder();
            $file = $this->source->path($folder, $change->key, $change->locale);

            if ($file === null || !$this->plain($file->path)) {
                return new WaitingFile($change, $folder, WaitingFile::UNKNOWN);
            }

            clearstatcache(true, $file->local);
            $kind = is_file($file->local) ? WaitingFile::CHANGED
                : ($change->action === Change::ACTION_AUDIO_DELETE ? WaitingFile::DELETED : WaitingFile::MISSING);

            return new WaitingFile($change, $folder, $kind, $file->path, $file->local);
        }, $this->lines());
    }

    /**
     * Mark every waiting file up to this line of the change log as moved.
     * A file changed after that line stays on the list.
     *
     * @return int  How many files the mark took off the list.
     */
    public function markMoved(int $upTo): int
    {
        $lines = $this->lines($upTo);
        $count = count($lines);

        if ($count === 0) {
            return 0;
        }

        // The newest line the mark really covers: a number from a request may be ahead of the log.
        $upTo = max(array_map(fn (Change $change) => $change->id, $lines));

        $actor = Actor::current();

        Change::create([
            'app' => config('translation-tool.app'),
            'locale' => '',
            'group' => Change::AUDIO_PREFIX,
            'key' => (string) $upTo,
            'action' => Change::ACTION_AUDIO_MOVED,
            'old_value' => null,
            'new_value' => (string) $count,
            'user_id' => $actor->id,
            'user_type' => $actor->type,
            'user_name' => $actor->name,
        ]);

        return $count;
    }

    /**
     * True for a path that can stand on a line of a file list and name an
     * entry of a zip: relative, forward slashes, no step up, one line.
     */
    protected function plain(string $path): bool
    {
        if ($path === '' || preg_match('#[\x00-\x1F\x7F\\\\]#', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

}
