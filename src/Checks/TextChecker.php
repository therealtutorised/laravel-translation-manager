<?php

namespace HighSolutions\TranslationManager\Checks;

/**
 * Checks a text before it is saved. Texts often reach pages unescaped, so
 * markup is held to a short list, and a translation must keep the parts of
 * the source text the application depends on. A failed check refuses the
 * text; nothing is ever stripped.
 */
class TextChecker
{

    const TAGS = ['br', 'b', 'strong', 'i', 'em', 'u', 'span', 'a', 'h3', 'p'];

    /**
     * Everyone: tags, attributes and links from the allowed lists. Translators
     * also keep the source text's markup, placeholders and plural ranges.
     *
     * @param  string|null  $source  The key's text in the source language; for a
     *                               source-language edit, the text being replaced.
     * @param  bool  $isSource  The text is in the source language itself.
     * @param  bool  $strict  The text comes from a translator.
     *
     * @throws TextRejected
     */
    public function check(string $text, ?string $source, bool $isSource, bool $strict): void
    {
        $elements = $this->allowedMarkup($text, $source);

        if (!$strict || $isSource || $source === null) {
            return;
        }

        if ($this->signature($elements) !== $this->signature($this->elements($source))) {
            throw new TextRejected('Use the same tags, links and styles as the source text.', 'checks.markup');
        }

        if ($this->placeholders($text) !== $this->placeholders($source)) {
            $names = implode(', ', $this->placeholders($source));

            throw $names === ''
                ? new TextRejected('The source text has no placeholders, so this text can not have any.', 'checks.noPlaceholders')
                : new TextRejected("Use the same placeholders as the source text: {$names}.", 'checks.placeholders', ['names' => $names]);
        }

        if ($this->templateVariables($text) !== $this->templateVariables($source)) {
            throw new TextRejected('Keep the {...} template words of the source text; each language has its own names for them.', 'checks.template');
        }

        if ($this->ranges($source) !== [] && $this->ranges($text) !== $this->ranges($source)) {
            throw new TextRejected('Use the same plural ranges as the source text, for example {0}, {1} and [2,*].', 'checks.ranges');
        }
    }

    /**
     * @return list<array{0: string, 1: array<string, string>}>
     *
     * @throws TextRejected
     */
    protected function allowedMarkup(string $text, ?string $source): array
    {
        // The raw text too: the parser may read a broken tag differently from a browser.
        preg_match_all('/<(?:\/?([a-zA-Z][^\s\/>]*)|[!?])/', $text, $raw);
        foreach ($raw[1] as $i => $name) {
            if ($name === '' || !in_array(strtolower($name), self::TAGS, true)) {
                throw new TextRejected('The tag ' . $raw[0][$i] . '> is not allowed.', 'checks.tag', ['tag' => $raw[0][$i] . '>']);
            }
        }

        preg_match_all('/<[a-zA-Z][^>]*/', $text, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/[\s\/"\']on[a-z]+\s*=/i', $tag)) {
                throw new TextRejected('Event attributes are not allowed.', 'checks.events');
            }
        }

        $known = [];
        foreach ($source === null ? [] : $this->elements($source) as [, $attributes]) {
            foreach ($attributes as $name => $value) {
                $known[$name][] = $value;
            }
        }

        $elements = $this->elements($text);
        foreach ($elements as [$tag, $attributes]) {
            if (!in_array($tag, self::TAGS, true)) {
                throw new TextRejected("The tag <{$tag}> is not allowed.", 'checks.tag', ['tag' => "<{$tag}>"]);
            }

            foreach ($attributes as $name => $value) {
                $allowed = match (true) {
                    $name === 'class', $name === 'style' => in_array($value, $known[$name] ?? [], true),
                    $tag === 'a' && $name === 'href' => $this->safeLink($value),
                    $tag === 'a' && $name === 'target' => $value === '_blank',
                    $tag === 'a' && $name === 'rel' => true,
                    default => false,
                };

                if (!$allowed) {
                    throw $name === 'href'
                        ? new TextRejected('Links may point only to https:, mailto: or a page of this site.', 'checks.link')
                        : new TextRejected("The attribute {$name} is not allowed here.", 'checks.attribute', ['attribute' => $name]);
                }
            }
        }

        return $elements;
    }

    /**
     * The elements of a text, parsed as HTML, with their attributes.
     *
     * @return list<array{0: string, 1: array<string, string>}>
     */
    protected function elements(string $html): array
    {
        if (!str_contains($html, '<')) {
            return [];
        }

        $document = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        $elements = [];
        foreach ((new \DOMXPath($document))->query('//*') as $node) {
            if ($node === $document->documentElement) {
                continue;
            }

            $attributes = [];
            foreach ($node->attributes as $attribute) {
                $attributes[strtolower($attribute->name)] = $attribute->value;
            }
            ksort($attributes);

            $elements[] = [strtolower($node->nodeName), $attributes];
        }

        return $elements;
    }

    protected function signature(array $elements): array
    {
        // Line breaks are layout; languages need them in different places.
        $elements = array_filter($elements, fn ($element) => $element[0] !== 'br');
        $signature = array_map(fn ($element) => json_encode($element), $elements);
        sort($signature);

        return $signature;
    }

    protected function safeLink(string $url): bool
    {
        // The parser leaves HTML5 entities like &colon; as they are; browsers decode them.
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Browsers ignore spaces and control characters in a link's scheme.
        $url = preg_replace('/[\x00-\x20\x7f]+/', '', $url);

        if (preg_match('/^(https|mailto):/i', $url)) {
            return true;
        }

        // Relative: no scheme of its own and not to another host.
        return !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) && !preg_match('#^[/\\\\]{2}#', $url);
    }

    /**
     * Placeholders (":name"), as a sorted set.
     *
     * @return list<string>
     */
    protected function placeholders(string $text): array
    {
        preg_match_all('/(?<![\w:%]):[A-Za-z_][A-Za-z0-9_]*/u', $text, $names);

        $all = array_values(array_unique($names[0]));
        sort($all);

        return $all;
    }

    /**
     * How many template words ("{NAME}") a text has. Their names are
     * translated, so only the count can be compared.
     */
    protected function templateVariables(string $text): int
    {
        return preg_match_all('/\{[^{}\s\d][^{}\s]*\}/u', $text);
    }

    /**
     * The plural ranges ("{0}", "[2,*]") at the start of each "|" form.
     * Without ranges, "|" may mean something else, and Laravel falls back
     * to the first form, so only ranges are compared.
     *
     * @return list<string>
     */
    protected function ranges(string $text): array
    {
        $ranges = [];

        foreach (explode('|', $text) as $form) {
            // Numbers only, so a template word like {NAME} is never taken for a range.
            if (preg_match('/^\s*(\{\s*-?\d+\s*\}|\[\s*(?:-?\d+|\*)\s*,\s*(?:-?\d+|\*)\s*\])/', $form, $m)) {
                $ranges[] = preg_replace('/\s+/', '', $m[1]);
            }
        }

        return $ranges;
    }

}
