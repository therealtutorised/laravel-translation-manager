<?php

namespace HighSolutions\TranslationManager\Ai;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Actor;
use HighSolutions\TranslationManager\Checks\TextChecker;
use HighSolutions\TranslationManager\Checks\TextRejected;
use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;

/**
 * Fills missing texts of one lang file with machine translations: a column
 * (one language, many keys), a row (one key, many languages) or both.
 *
 * Only texts that are missing are sent: the source has a text, and neither
 * the lang file nor the tool has one in that language. Existing texts are
 * never touched. Each result goes through the translator checks, for admins
 * too, and is written at once with the AI mark.
 */
class AiFiller
{

    /** Source characters one request sends at most (times its languages), so an answer fits the output limit. */
    const MAX_CHARS = 12000;

    public function __construct(
        protected TranslationProvider $provider,
        protected LangFiles $files,
        protected Saver $saver,
        protected TextChecker $checker,
        protected Access $access,
    ) {
    }

    /**
     * The missing texts the user may fill, by key.
     *
     * @param  string[]  $locales  Target languages.
     * @param  string[]  $keys  Keys of the file; empty for all.
     * @param  array<string, true>  $skip  "locale|key" pairs to leave out.
     * @return array<string, list<string>>  key => locales
     */
    public function pending(string $file, array $locales, array $keys = [], array $skip = []): array
    {
        $source = $this->files->sourceLocale();
        if ($source === null) {
            return [];
        }

        $sourceTexts = $this->files->read($source, $file);
        $locales = array_values(array_filter(array_unique($locales), fn ($locale) => $locale !== $source && $this->files->localeExists($locale)));

        if ($locales === []) {
            return [];
        }

        $stored = [];
        foreach (Translation::where('group', $file)->whereIn('locale', $locales)->whereNotNull('value')->toBase()->get(['locale', 'key']) as $row) {
            $stored[$row->locale . '|' . $row->key] = true;
        }

        $fileTexts = [];
        foreach ($locales as $locale) {
            $fileTexts[$locale] = $this->files->read($locale, $file);
        }

        $pending = [];
        foreach (array_unique(array_map('strval', $keys === [] ? array_keys($sourceTexts) : $keys)) as $key) {
            $key = (string) $key;
            if (trim((string) ($sourceTexts[$key] ?? '')) === '') {
                continue;
            }

            foreach ($locales as $locale) {
                $pair = $locale . '|' . $key;
                if (isset($skip[$pair]) || isset($stored[$pair]) || (string) ($fileTexts[$locale][$key] ?? '') !== '') {
                    continue;
                }

                if ($this->access->canEdit($locale, $file, $key)) {
                    $pending[$key][] = $locale;
                }
            }
        }

        return $pending;
    }

    /**
     * Translate up to $limit missing texts and write them with the AI mark.
     *
     * Texts the model didn't return, declined, or that failed the checks or
     * the save, come back in failed or refused, so the page skips them next time.
     *
     * @return array{filled: int, failed: list<string>, refused: list<array{name: string, msg: string}>, left: int}
     *         failed and refused hold "locale|key"; left counts the missing texts not sent this time
     *
     * @throws AiException  The service failed; nothing was written.
     */
    public function fill(string $file, array $locales, array $keys, array $skip, int $limit, ?Actor $actor = null): array
    {
        $pending = $this->pending($file, $locales, $keys, $skip);
        $total = array_sum(array_map('count', $pending));

        $source = $this->files->sourceLocale();
        if ($total === 0 || $source === null) {
            return ['filled' => 0, 'failed' => [], 'refused' => [], 'left' => 0];
        }

        $sourceTexts = $this->files->read($source, $file);
        $contextLocale = (string) config('translation-manager.ai.context_locale');
        $contextTexts = $contextLocale !== '' && $contextLocale !== $source && $this->files->localeExists($contextLocale)
            ? $this->files->read($contextLocale, $file)
            : [];

        $items = [];
        $keysById = [];
        $names = [];
        $taken = 0;
        $chars = 0;
        foreach ($pending as $key => $targets) {
            $targets = array_slice($targets, 0, $limit - $taken);
            $size = mb_strlen((string) $sourceTexts[$key]) * count($targets);
            // The first text always goes, however long, so a long text is never stuck.
            if ($targets === [] || ($items !== [] && $chars + $size > self::MAX_CHARS)) {
                break;
            }
            $chars += $size;

            $id = 'k' . count($items);
            $keysById[$id] = $key;
            // A target language is never its own context.
            $context = in_array($contextLocale, $targets, true) ? null : ($contextTexts[$key] ?? null);
            $items[$id] = ['source' => (string) $sourceTexts[$key], 'context' => is_string($context) ? $context : null, 'targets' => $targets];
            foreach ($targets as $locale) {
                $names[$locale] ??= $this->languageName($locale);
            }
            $taken += count($targets);
        }

        try {
            $results = $this->provider->translate($items, $this->languageName($source), $names);
        } catch (AiException $e) {
            if (!$e->batch) {
                throw $e;
            }

            // Declined or too long: skip these texts and let the page go on with the rest.
            $refused = [];
            foreach ($items as $id => $item) {
                foreach ($item['targets'] as $locale) {
                    $refused[] = ['name' => $locale . '|' . $keysById[$id], 'msg' => $e->getMessage()];
                }
            }

            return ['filled' => 0, 'failed' => [], 'refused' => $refused, 'left' => $total - $taken];
        }

        $byLocale = [];
        $failed = [];
        $refused = [];
        foreach ($items as $id => $item) {
            $key = $keysById[$id];
            foreach ($item['targets'] as $locale) {
                $text = trim((string) ($results[$id][$locale] ?? ''));
                if ($text === '') {
                    $failed[] = $locale . '|' . $key;
                    continue;
                }

                // The translator checks hold for every AI text: the model must keep the source's markup and placeholders.
                try {
                    $this->checker->check($text, $item['source'], false, true);
                } catch (TextRejected $e) {
                    $refused[] = ['name' => $locale . '|' . $key, 'msg' => $e->getMessage()];
                    continue;
                }

                $byLocale[$locale][$key] = $text;
            }
        }

        $filled = 0;
        foreach ($byLocale as $locale => $texts) {
            // One language's failed write must not hide what the others saved.
            try {
                $filled += count($this->saver->saveMany($locale, $file, $texts, $actor, ai: true));
            } catch (LangFileException $e) {
                foreach (array_keys($texts) as $key) {
                    $refused[] = ['name' => $locale . '|' . $key, 'msg' => $e->getMessage()];
                }
            }
        }

        return ['filled' => $filled, 'failed' => $failed, 'refused' => $refused, 'left' => $total - $taken];
    }

    /**
     * A language's name for the prompt; codes like "se" are never sent bare.
     */
    public function languageName(string $locale): string
    {
        return (string) (config('translation-manager.ai.language_names')[$locale] ?? $locale);
    }

}
