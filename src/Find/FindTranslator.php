<?php

namespace HighSolutions\TranslationManager\Find;

use Illuminate\Translation\Translator;

/**
 * The application's translator for one find-mode request: every text from
 * the lang files ends in its key's hidden code. In the Keys language the key
 * is shown in place of the text.
 */
class FindTranslator extends Translator
{

    protected Marker $marker;

    protected bool $keys = false;

    public static function wrap(Translator $translator, Marker $marker, bool $keys): static
    {
        $new = new static($translator->getLoader(), $translator->getLocale());
        $new->setFallback($translator->getFallback());
        $new->setSelector($translator->getSelector());
        $new->marker = $marker;
        $new->keys = $keys;

        return $new;
    }

    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        // Packages' texts aren't in the lang files, and a missing key comes back as itself.
        if (!is_string($key) || str_contains($key, '::') || $line === $key) {
            return $line;
        }

        return $this->mark($line, $key);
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
