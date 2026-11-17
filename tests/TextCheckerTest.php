<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Checks\TextChecker;
use HighSolutions\TranslationManager\Checks\TextRejected;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase as BaseTestCase;

class TextCheckerTest extends BaseTestCase
{

    public static function refused(): array
    {
        // text, source text, from a translator
        return [
            'script tag' => ['<script>alert(1)</script>', null, false],
            'image with handler' => ['<img src=x onerror=alert(1)>', null, false],
            'event attribute' => ['<b onclick="go()">Hi</b>', '<b>Hei</b>', false],
            'script link' => ['<a href="javascript:alert(1)">x</a>', '<a href="/x">y</a>', false],
            'script link with tab' => ["<a href=\"java\tscript:alert(1)\">x</a>", '<a href="/x">y</a>', false],
            'script link with an entity colon' => ['<a href="javascript&colon;alert(1)">x</a>', null, false],
            'script link with an entity tab' => ['<a href="java&Tab;script:alert(1)">x</a>', null, false],
            'link to another host' => ['<a href="//evil.example/x">x</a>', '<a href="/x">y</a>', false],
            'comment' => ['Hi <!-- x -->', 'Hei', false],
            'class not in source' => ['<span class="evil">x</span>', '<span>y</span>', false],
            'translator adds a tag' => ['<b>Hello</b>', 'Hei', true],
            'translator changes a link' => ['<a href="/other">x</a>', '<a href="/x">y</a>', true],
            'translator drops a placeholder' => ['Hello', 'Hei :name', true],
            'translator drops a template word' => ['Student:', 'Oppilas: {NAME}', true],
            'translator changes plural ranges' => ['{0} none|[1,*] some', '{0} ei|{1} yksi|[2,*] monta', true],
        ];
    }

    public static function accepted(): array
    {
        return [
            'same tags and placeholder' => ['Hello <b>:name</b>', 'Hei <b>:name</b>', true],
            'https link, new tab' => ['<a href="https://example.com" target="_blank">x</a>', '<a href="https://example.com" target="_blank">y</a>', true],
            'mailto link' => ['<a href="mailto:info@example.com">x</a>', null, false],
            'paragraph' => ['<p>Line</p>', '<p>Rivi</p>', true],
            'class from source' => ['<span class="note">x</span>', '<span class="note">y</span>', true],
            'other line breaks' => ['One long line', 'Yksi<br/>kaksi', true],
            'template word in its own language' => ['Student: {STUDENT}', 'Oppilas: {OPPILAS}', true],
            'plural forms the source lacks' => ['{1} One :n|[2,*] Many :n', ':n kpl', true],
            'admin adds a placeholder' => ['The :attribute is wrong.', 'Kenttä on väärin.', false],
            'a less-than sign' => ['a < b', 'a < b', true],
            'template word at the start' => ['{NIMI} vann', '{NAME} voitti', true],
        ];
    }

    /**
     * What: harmful markup and links that run script or leave the site are
     * refused for everyone; a translation that drops the source's markup,
     * placeholders, template words or plural ranges is refused for translators.
     * Where: TextChecker::check(), which every save runs.
     * Why: texts reach pages unescaped, so a bad text can run script for
     * every visitor or break a page.
     */
    #[DataProvider('refused')]
    public function test_harmful_or_broken_texts_are_refused(string $text, ?string $source, bool $translator)
    {
        $this->expectException(TextRejected::class);

        (new TextChecker)->check($text, $source, false, $translator);
    }

    /**
     * What: ordinary translations with the source's own markup, safe links,
     * their own line breaks, template-word names and plural forms pass.
     * Where: TextChecker::check().
     * Why: a check that refuses good texts would stop translators working.
     */
    #[DataProvider('accepted')]
    public function test_good_texts_pass(string $text, ?string $source, bool $translator)
    {
        (new TextChecker)->check($text, $source, false, $translator);

        $this->addToAssertionCount(1);
    }

}
