<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\TextDiff;

class TextDiffTest extends TestCase
{

    /**
     * What: two versions of a text come back as HTML where a changed word is
     * marked, a word that changed a little has its changed letters marked,
     * everything is escaped, and two texts with little in common carry no
     * marks at all.
     * Where: TextDiff::marked().
     * Why: the waiting list prints this HTML as it is, and the texts are
     * written by translators; a small change (a quote mark) must show, and a
     * text must never become markup.
     */
    public function test_changed_words_and_letters_are_marked_and_texts_escaped()
    {
        [$was, $now] = TextDiff::marked('Press "Go" and wait', 'Press “Go” and listen');
        $this->assertSame('Press <span class="tm-word"><span class="tm-char">&quot;</span>Go<span class="tm-char">&quot;</span></span> and <span class="tm-word">wait</span>', $was);
        $this->assertSame('Press <span class="tm-word"><span class="tm-char">“</span>Go<span class="tm-char">”</span></span> and <span class="tm-word">listen</span>', $now);

        [$was, $now] = TextDiff::marked("Use <b> here\nnow", "Use <i> here\nnow");
        $this->assertSame("Use <span class=\"tm-word\">&lt;<span class=\"tm-char\">b</span>&gt;</span> here<br />\nnow", $was);
        $this->assertSame("Use <span class=\"tm-word\">&lt;<span class=\"tm-char\">i</span>&gt;</span> here<br />\nnow", $now);

        $this->assertSame(['one two &amp; three', 'four five six seven'], TextDiff::marked('one two & three', 'four five six seven'));
    }
}
