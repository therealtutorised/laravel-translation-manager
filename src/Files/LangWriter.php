<?php

namespace HighSolutions\TranslationManager\Files;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\ParserFactory;

/**
 * Changes single texts in the source of a lang file and leaves the rest as it is.
 *
 * The file is parsed and printed back with the format-preserving printer, so
 * key order, comments, indents and quote styles of untouched lines stay byte
 * for byte. A file is never rebuilt from an array. A removed key is cut out
 * of the source itself, so the comments around it stay too.
 */
class LangWriter
{

    /**
     * Apply text changes to the source of a lang file.
     *
     * @param  string       $code     The file's source; '' for a file that doesn't exist yet.
     * @param  array        $changes  Dotted key => new text; null removes the key.
     * @param  string|null  $sourceCode  Source of the same file in the source language. A key
     *                                   that is new here lands after the same neighbour as there.
     * @return string  The new source.
     *
     * @throws LangFileException  When the file isn't a plain "return [...]" file.
     */
    public function apply(string $code, array $changes, ?string $sourceCode = null): string
    {
        if (trim($code) === '') {
            $code = "<?php\n\nreturn [\n];\n";
        }

        // One at a time: a removal moves everything after it.
        foreach (array_keys($changes, null, true) as $key) {
            $code = $this->remove($code, (string) $key);
            unset($changes[$key]);
        }

        if ($changes === []) {
            return $code;
        }

        $parser = (new ParserFactory)->createForHostVersion();

        try {
            $oldStmts = $parser->parse($code);
            $oldTokens = $parser->getTokens();
            // A second parser: parsing replaces the tokens the printer needs.
            $sourceArray = $sourceCode === null ? null
                : $this->returnedArray((new ParserFactory)->createForHostVersion()->parse($sourceCode) ?? []);
        } catch (\PhpParser\Error $e) {
            throw new LangFileException('The file could not be parsed: ' . $e->getMessage(), 'errors.fileBroken');
        }

        $traverser = new NodeTraverser(new CloningVisitor);
        $newStmts = $traverser->traverse($oldStmts);

        $array = $this->returnedArray($newStmts);
        if ($array === null) {
            throw new LangFileException('The file does not return a plain array.', 'errors.fileBroken');
        }

        foreach ($changes as $key => $text) {
            $key = (string) $key;
            $item = $this->findItem($array, $key);

            if ($item !== null) {
                $item->value = $this->stringNode((string) $text, $item->value);
            } else {
                $this->insert($array, $key, (string) $text, $sourceArray);
            }
        }

        $printer = new MultilineArrayPrinter([
            'newline' => str_contains($code, "\r\n") ? "\r\n" : "\n",
            'indent' => $this->indentOf($code),
            'shortArraySyntax' => $array->getAttribute('kind') !== Array_::KIND_LONG,
        ]);

        return $printer->printFormatPreserving($newStmts, $oldStmts, $oldTokens);
    }

    /**
     * The indent the file uses: a tab, or the spaces of its first indented line.
     */
    protected function indentOf(string $code): string
    {
        if (preg_match('/^(\t| +)\S/m', $code, $match)) {
            return $match[1][0] === "\t" ? "\t" : $match[1];
        }

        return '    ';
    }

    /**
     * The array a lang file returns, or null when the file has another shape.
     */
    protected function returnedArray(array $stmts): ?Array_
    {
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Return_) {
                return $stmt->expr instanceof Array_ ? $stmt->expr : null;
            }
        }

        return null;
    }

    /**
     * Find the item a dotted key points to. A literal key that itself holds
     * dots ('a.b' => '...') wins over nesting, the same way Laravel reads it.
     */
    protected function findItem(Array_ $array, string $key): ?ArrayItem
    {
        $path = $this->itemPath($array, $key);

        return $path === null ? null : end($path);
    }

    /**
     * The items from the outermost array down to the one a dotted key points to.
     *
     * @return ArrayItem[]|null
     */
    protected function itemPath(Array_ $array, string $key): ?array
    {
        foreach ($this->keyedItems($array) as $name => $item) {
            $name = (string) $name;

            if ($name === $key) {
                return $item->value instanceof Array_ ? null : [$item];
            }

            if ($item->value instanceof Array_ && str_starts_with($key, $name . '.')) {
                $rest = $this->itemPath($item->value, substr($key, strlen($name) + 1));
                if ($rest !== null) {
                    return array_merge([$item], $rest);
                }
            }
        }

        return null;
    }

    /**
     * Cut a key out of the source: its own line, with a comment after it on
     * that line. Comments on the lines above stay. An array that the key
     * leaves empty, with no comment inside, goes with it.
     *
     * @throws LangFileException  When the file isn't a plain "return [...]" file.
     */
    protected function remove(string $code, string $key): string
    {
        $parser = (new ParserFactory)->createForHostVersion();

        try {
            $array = $this->returnedArray($parser->parse($code) ?? []);
        } catch (\PhpParser\Error $e) {
            throw new LangFileException('The file could not be parsed: ' . $e->getMessage(), 'errors.fileBroken');
        }

        if ($array === null) {
            throw new LangFileException('The file does not return a plain array.', 'errors.fileBroken');
        }

        $path = $this->itemPath($array, $key);
        if ($path === null) {
            return $code;
        }

        $tokens = $parser->getTokens();
        $item = array_pop($path);

        // Walk up while the item is all its array holds.
        while ($path !== [] && $this->holdsOnly(end($path)->value, $item, $tokens)) {
            $item = array_pop($path);
        }

        [$from, $to] = $this->span($item, $tokens);

        return substr($code, 0, $from) . substr($code, $to);
    }

    /**
     * True when the array has no other item and no comment besides this item.
     *
     * @param  \PhpParser\Token[]  $tokens
     */
    protected function holdsOnly(Array_ $array, ArrayItem $item, array $tokens): bool
    {
        if (count($array->items) !== 1) {
            return false;
        }

        for ($i = $array->getStartTokenPos(); $i <= $array->getEndTokenPos(); $i++) {
            $inItem = $i >= $item->getStartTokenPos() && $i <= $item->getEndTokenPos();
            if (!$inItem && $tokens[$i]->is([T_COMMENT, T_DOC_COMMENT])) {
                return false;
            }
        }

        return true;
    }

    /**
     * The part of the source to cut for an item, as byte offsets [from, to).
     *
     * @param  \PhpParser\Token[]  $tokens
     * @return array{0: int, 1: int}
     */
    protected function span(ArrayItem $item, array $tokens): array
    {
        $first = $item->getStartTokenPos();
        $last = $item->getEndTokenPos();
        $end = fn (int $i) => $tokens[$i]->pos + strlen($tokens[$i]->text);
        $space = fn (int $i) => isset($tokens[$i]) && $tokens[$i]->is(T_WHITESPACE);

        // The item's comma goes with it.
        $comma = $space($last + 1) ? $last + 2 : $last + 1;
        $hasComma = isset($tokens[$comma]) && $tokens[$comma]->text === ',';
        if ($hasComma) {
            $last = $comma;
        }

        // On a line of its own: cut the whole line, with a comment that ends it.
        $before = $first - 1;
        if ($space($before) && str_contains($tokens[$before]->text, "\n")) {
            $next = $last + 1;
            if ($space($next) && !str_contains($tokens[$next]->text, "\n")) {
                $next++;
            }
            if (isset($tokens[$next]) && $tokens[$next]->is(T_COMMENT) && !str_contains($tokens[$next]->text, "\n")) {
                $next++;
            }
            if ($space($next) && str_contains($tokens[$next]->text, "\n")) {
                return [
                    $tokens[$before]->pos + strrpos($tokens[$before]->text, "\n") + 1,
                    $tokens[$next]->pos + strpos($tokens[$next]->text, "\n") + 1,
                ];
            }
        }

        // Among others on one line: cut it with the space after its comma.
        if ($hasComma) {
            return [$tokens[$first]->pos, $space($last + 1) ? $end($last + 1) : $end($last)];
        }

        // The last one on its line: the comma before it goes too.
        $previous = $space($before) ? $before - 1 : $before;
        $from = isset($tokens[$previous]) && $tokens[$previous]->text === ',' ? $tokens[$previous]->pos : $tokens[$first]->pos;

        return [$from, $end($last)];
    }

    /**
     * The items of an array by the key PHP gives them. Spreads and computed
     * keys are skipped: the writer can't name them.
     *
     * @return array<string|int, ArrayItem>
     */
    protected function keyedItems(Array_ $array): array
    {
        $items = [];
        $next = 0;

        foreach ($array->items as $item) {
            if ($item === null || $item->unpack) {
                continue;
            }

            if ($item->key === null) {
                $items[$next++] = $item;
            } elseif ($item->key instanceof String_ || $item->key instanceof Int_) {
                $items[$item->key->value] = $item;
                if (is_int($item->key->value) && $item->key->value >= $next) {
                    $next = $item->key->value + 1;
                }
            }
        }

        return $items;
    }

    /**
     * Insert a key that the file doesn't have yet.
     */
    protected function insert(Array_ $array, string $key, string $text, ?Array_ $sourceArray): void
    {
        $path = ($sourceArray ? $this->pathInSource($sourceArray, $key) : null) ?? $this->guessPath($array, $key);

        foreach ($path as $depth => $name) {
            $last = $depth === count($path) - 1;
            $existing = $this->keyedItems($array)[$name] ?? null;

            if (!$last && $existing !== null && $existing->value instanceof Array_) {
                $array = $existing->value;
                $sourceArray = $this->childArray($sourceArray, $name);
                continue;
            }

            if ($existing !== null) {
                throw new LangFileException("The key [{$key}] clashes with an existing key that isn't a text.", 'errors.keyClash', ['key' => $key]);
            }

            $value = $last ? $this->stringNode($text) : new Array_([], ['kind' => $array->getAttribute('kind', Array_::KIND_SHORT)]);
            $item = new ArrayItem($value, new String_((string) $name));

            // The printer can't tell how an empty array is laid out, so it is printed anew.
            if (count($array->items) === 0) {
                $array->setAttribute('origNode', null);
            }

            array_splice($array->items, $this->position($array, (string) $name, $sourceArray), 0, [$item]);

            if (!$last) {
                $array = $value;
                $sourceArray = $this->childArray($sourceArray, $name);
            }
        }
    }

    /**
     * The key's path of array keys in the source-language file, or null when it isn't there.
     */
    protected function pathInSource(Array_ $array, string $key): ?array
    {
        foreach ($this->keyedItems($array) as $name => $item) {
            $name = (string) $name;

            if ($name === $key && !$item->value instanceof Array_) {
                return [$name];
            }

            if ($item->value instanceof Array_ && str_starts_with($key, $name . '.')) {
                $rest = $this->pathInSource($item->value, substr($key, strlen($name) + 1));
                if ($rest !== null) {
                    return array_merge([$name], $rest);
                }
            }
        }

        return null;
    }

    /**
     * Path for a key no file knows: follow existing parent arrays, then nest on dots.
     */
    protected function guessPath(Array_ $array, string $key): array
    {
        foreach ($this->keyedItems($array) as $name => $item) {
            $name = (string) $name;

            if ($item->value instanceof Array_ && str_starts_with($key, $name . '.')) {
                return array_merge([$name], $this->guessPath($item->value, substr($key, strlen($name) + 1)));
            }
        }

        return explode('.', $key);
    }

    protected function childArray(?Array_ $array, string|int $name): ?Array_
    {
        $item = $array ? ($this->keyedItems($array)[$name] ?? null) : null;

        return $item && $item->value instanceof Array_ ? $item->value : null;
    }

    /**
     * Where a new key goes: right after its nearest earlier neighbour in the
     * source-language file that this file also has. Without one, at the top
     * when the source knows the key, else at the end.
     */
    protected function position(Array_ $array, string $name, ?Array_ $sourceArray): int
    {
        $sourceNames = $sourceArray ? array_map('strval', array_keys($this->keyedItems($sourceArray))) : [];
        $index = array_search($name, $sourceNames, true);

        if ($index === false) {
            return count($array->items);
        }

        $own = $this->keyedItems($array);

        for ($i = $index - 1; $i >= 0; $i--) {
            $neighbour = $own[$sourceNames[$i]] ?? null;
            if ($neighbour !== null) {
                return array_search($neighbour, $array->items, true) + 1;
            }
        }

        return 0;
    }

    /**
     * A string node for the new text, in the quote style of the node it replaces.
     */
    protected function stringNode(string $text, ?Node $old = null): String_
    {
        $attributes = [];

        if ($old instanceof String_) {
            foreach (['kind', 'docLabel', 'docIndentation'] as $name) {
                if ($old->hasAttribute($name)) {
                    $attributes[$name] = $old->getAttribute($name);
                }
            }
        }

        return new String_($text, $attributes);
    }

}
