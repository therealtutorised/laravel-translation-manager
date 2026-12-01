<?php

namespace HighSolutions\TranslationManager\Find;

use Illuminate\Translation\Translator;

/**
 * The application's translator for one find-mode request: every text from
 * the lang files ends in its key's hidden code. Where the application has
 * switched it on, so does a key that is shown as itself because its text is
 * missing. In the Keys language the key is shown in place of the text.
 */
class FindTranslator extends Translator
{

    protected Marker $marker;

    protected bool $keys = false;

    /** @var bool  A key shown as itself, its text missing, gets a code too. */
    protected bool $missing = false;

    /** @var int  Above zero while has() is asking: get() answers without codes then. */
    protected int $checking = 0;

    public static function wrap(Translator $translator, Marker $marker, bool $keys, bool $missing = false): static
    {
        $new = new static($translator->getLoader(), $translator->getLocale());
        $new->setFallback($translator->getFallback());
        $new->setSelector($translator->getSelector());
        $new->marker = $marker;
        $new->keys = $keys;
        $new->missing = $missing;

        return $new;
    }

    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        // Packages' texts aren't in the lang files.
        if (!is_string($key) || str_contains($key, '::') || $this->checking > 0) {
            return $line;
        }

        // A missing key comes back as itself.
        if ($line === $key) {
            return $this->missing ? $this->marker->missing($key) : $line;
        }

        return $this->mark($line, $key);
    }

    /**
     * The translator tells a missing text by getting the key itself back from get().
     */
    public function has($key, $locale = null, $fallback = true)
    {
        $this->checking++;

        try {
            return parent::has($key, $locale, $fallback);
        } finally {
            $this->checking--;
        }
    }

    /**
     * A key that names a whole file or a branch of one gives an array; it keeps its shape.
     */
    protected function mark($line, string $key)
    {
        if (is_string($line)) {
            return $this->marker->mark($line, $key, $this->keys);
        }

        if (is_array($line)) {
            foreach ($line as $name => $value) {
                $line[$name] = $this->mark($value, $key . '.' . $name);
            }
        }

        return $line;
    }

}
