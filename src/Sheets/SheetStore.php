<?php

namespace HighSolutions\TranslationManager\Sheets;

use HighSolutions\TranslationManager\Actor;
use HighSolutions\TranslationManager\Files\LangFileException;
use JsonException;

/**
 * Keeps what an uploaded spreadsheet holds between the upload and the
 * confirm, so the person can check the list before anything is saved.
 *
 * Each upload is one JSON file in the tool's storage folder, named by a
 * random token and tied to the person who uploaded it: nobody else can open
 * or confirm it. An upload is forgotten after an hour.
 */
class SheetStore
{

    /** Seconds an upload waits for its confirm. */
    const KEEP = 3600;

    const TOKEN_PATTERN = '/^[a-f0-9]{40}$/';

    public function __construct(protected string $directory)
    {
    }

    /**
     * Keep an upload, as SheetReader::read() returns it.
     *
     * @return string  The token that names it.
     *
     * @throws LangFileException  The upload could not be kept.
     */
    public function put(array $upload, ?Actor $actor = null): string
    {
        $this->sweep();

        try {
            $json = json_encode(['owner' => $this->owner($actor), 'upload' => $upload], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            // A text that is not UTF-8: no spreadsheet program writes one.
            throw new SheetRejected('The spreadsheet could not be kept: ' . $e->getMessage(), 'sheet.errors.unreadable');
        }

        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }

        $token = bin2hex(random_bytes(20));
        if (@file_put_contents($this->file($token), $json, LOCK_EX) === false) {
            throw new LangFileException('The uploaded spreadsheet could not be kept.', 'errors.storage');
        }

        return $token;
    }

    /**
     * The upload a token names, or null when there is none for this person: a wrong token, another person's upload, or one older than an hour.
     */
    public function get(string $token, ?Actor $actor = null): ?array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $file = $this->file($token);
        $time = @filemtime($file);
        if ($time === false || $time < time() - self::KEEP) {
            return null;
        }

        $kept = json_decode((string) @file_get_contents($file), true);

        $owner = $this->owner($actor);
        if (!is_array($kept) || !is_array($kept['upload'] ?? null) || $owner === null || ($kept['owner'] ?? null) !== $owner) {
            return null;
        }

        return $kept['upload'];
    }

    public function forget(string $token): void
    {
        if (preg_match(self::TOKEN_PATTERN, $token)) {
            @unlink($this->file($token));
        }
    }

    /**
     * Remove the uploads nobody confirmed in time.
     */
    protected function sweep(): void
    {
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            if ((int) @filemtime($file) < time() - self::KEEP) {
                @unlink($file);
            }
        }
    }

    /**
     * Who an upload belongs to, or null for nobody: an upload without a person can't be opened.
     */
    protected function owner(?Actor $actor): ?string
    {
        $actor ??= Actor::current();

        return $actor->id === null ? null : Actor::key($actor->type, $actor->id);
    }

    protected function file(string $token): string
    {
        return $this->directory . '/' . $token . '.json';
    }

}
