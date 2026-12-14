<?php

namespace HighSolutions\TranslationManager\Files;

/**
 * Remembers the lang files the last check could not read or write, and when
 * it last tried each, so the check on every request tries them again and
 * admins can be told. The list is no file at all while nothing has failed.
 */
class Failures
{

    /** Seconds between two tries of a failed file, so a file that stays broken costs little. */
    const RETRY_AFTER = 60;

    /** @var array<string, int>|null  "locale/group" => time of the last try */
    protected $known;

    public function __construct(protected string $directory)
    {
    }

    /**
     * @return list<string>  "locale/group" names.
     */
    public function names(): array
    {
        return array_keys($this->all());
    }

    /**
     * The failed files it is time to try again.
     *
     * @return list<string>  "locale/group" names.
     */
    public function due(): array
    {
        $before = now()->getTimestamp() - self::RETRY_AFTER;

        return array_keys(array_filter($this->all(), fn ($tried) => $tried <= $before));
    }

    /**
     * Read the saved list again: another request may have changed it.
     */
    public function refresh(): void
    {
        $this->known = null;
    }

    public function set(string $name, bool $failed): void
    {
        $this->all();

        if ($failed) {
            $this->known[$name] = now()->getTimestamp();
        } else {
            unset($this->known[$name]);
        }
    }

    public function save(): void
    {
        if ($this->all() === []) {
            @unlink($this->file());

            return;
        }

        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }

        // Write a temp file and rename it, so a reader never sees half a list.
        $temp = $this->file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temp, json_encode($this->all())) === false || !@rename($temp, $this->file())) {
            @unlink($temp);

            throw new LangFileException('The tool\'s storage folder is not writable.', 'errors.storage');
        }
    }

    protected function all(): array
    {
        if ($this->known === null) {
            // Asked on every request: most of the time there is no file to open.
            $json = is_file($this->file()) ? @file_get_contents($this->file()) : false;
            $known = $json === false ? null : json_decode($json, true);
            // Anything that is not "locale/group" => time is dropped: a damaged list must not stop the check.
            $this->known = is_array($known) ? array_filter($known, fn ($tried, $name) => is_int($tried) && str_contains((string) $name, '/'), ARRAY_FILTER_USE_BOTH) : [];
        }

        return $this->known;
    }

    protected function file(): string
    {
        return $this->directory . '/failures.json';
    }

}
