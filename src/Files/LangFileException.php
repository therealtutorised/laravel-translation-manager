<?php

namespace HighSolutions\TranslationManager\Files;

use Illuminate\Support\Facades\Lang;
use RuntimeException;

/**
 * A lang file can't be read or written safely, so nothing was changed.
 */
class LangFileException extends RuntimeException
{

    /**
     * @param  string  $message  In English, for the log.
     * @param  string|null  $key  The key under "panel" of the text the person sees.
     * @param  array<string, string>  $replace  That text's placeholders.
     */
    public function __construct(string $message, protected ?string $key = null, protected array $replace = [])
    {
        parent::__construct($message);
    }

    /**
     * What the person sees: in their language when the tool has the text in it.
     */
    public function text(): string
    {
        $key = 'translation-tool::panel.' . $this->key;

        return $this->key !== null && Lang::has($key) ? trans($key, $this->replace) : $this->getMessage();
    }

}
