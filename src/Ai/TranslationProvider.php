<?php

namespace HighSolutions\TranslationManager\Ai;

/**
 * Machine translation for the AI button. The package binds the Claude
 * provider; an application or a test can bind its own.
 */
interface TranslationProvider
{

    /**
     * Translate a batch of texts, each into one or more languages.
     *
     * @param  array<string, array{source: string, context: string|null, targets: list<string>}>  $items
     *         id => source text, the key's text in the context language (or null), target locale codes
     * @param  string  $sourceLanguage  The source language's name, like "Finnish".
     * @param  array<string, string>  $languageNames  Target locale code => name, like "se" => "Swedish".
     * @return array<string, array<string, string>>  id => [locale => text]; a missing pair failed
     *
     * @throws AiException  The whole batch failed.
     */
    public function translate(array $items, string $sourceLanguage, array $languageNames): array;

}
