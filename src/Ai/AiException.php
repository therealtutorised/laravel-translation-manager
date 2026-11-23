<?php

namespace HighSolutions\TranslationManager\Ai;

use RuntimeException;

/**
 * A machine translation batch failed. The message is shown to the person
 * who ran it, so it never holds the provider's own error text.
 */
class AiException extends RuntimeException
{

    /**
     * @param  bool  $batch  The model answered but declined this batch, or it was too long:
     *                       the texts are skipped and the next batch may still work.
     */
    public function __construct(string $message, public readonly bool $batch = false)
    {
        parent::__construct($message);
    }

}
