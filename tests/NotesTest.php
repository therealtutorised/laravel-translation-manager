<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Deleter;
use HighSolutions\TranslationManager\Finder;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Models\Note;
use HighSolutions\TranslationManager\Notes;

class NotesTest extends TestCase
{

    protected Account $account;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
        ]);
        $app['config']->set('translation-tool.default_content_group', 'common');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en', 'de'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}'];\n");
            $this->putLang($locale, 'mixed', "<?php\n\nreturn ['save' => 'Save {$locale}', 'other' => 'Other'];\n");
            $this->putLang($locale, 'closed', "<?php\n\nreturn ['word' => 'Word'];\n");
        }
        app(Importer::class)->importAll();

        // Edits English in the content group "teacher": the file teacher, and the key save of the file mixed.
        $this->account = $this->translator();
    }

    protected function asAdmin(int $id = 1): static
    {
        return $this->actingAsTranslator(null)->actingAs($this->user('admin', $id));
    }

    /**
     * What: a translator reads the notes of a key they may see, but not the
     * note of a text in a language outside their grant, of a key outside
     * their content groups or of a file they don't see; and can't write one
     * in any of those places.
     * Where: Notes::ofKey(), ofFile() and marks() behind the pages, and NoteController::store().
     * Why: notes are free text about texts a translator may not be allowed
     * to see, and anyone can send the form's request by hand.
     */
    public function test_a_person_reads_and_writes_notes_only_on_what_they_may_see()
    {
        $this->asAdmin();
        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'body' => 'For everyone'])->assertRedirect();
        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'lang' => 'de', 'body' => 'About German'])->assertRedirect();
        $this->post('/translations/notes/add/mixed', ['key' => 'other', 'body' => 'Outside the group'])->assertRedirect();
        $this->post('/translations/notes/add/mixed', ['body' => 'On the mixed file'])->assertRedirect();
        $this->post('/translations/notes/add/closed', ['body' => 'On the closed file'])->assertRedirect();
        $this->assertSame(5, Note::count());

        $this->actingAsTranslator($this->account);
        $this->get('/translations/text/teacher?key=title')->assertOk()->assertSee('For everyone')->assertDontSee('About German');
        $this->get('/translations/view/teacher')->assertOk()->assertSee('For everyone')->assertDontSee('About German');
        // The file is theirs through one key; the other key's note stays out of the grid.
        $this->get('/translations/view/mixed')->assertOk()->assertSee('On the mixed file')->assertDontSee('Outside the group');
        $this->assertCount(0, app(Notes::class)->ofKey('mixed', 'other'));
        $this->assertCount(0, app(Notes::class)->ofFile('closed'));

        $this->post('/translations/notes/add/mixed', ['key' => 'other', 'body' => 'x'])->assertForbidden();
        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'lang' => 'de', 'body' => 'x'])->assertForbidden();
        $this->post('/translations/notes/add/closed', ['body' => 'x'])->assertForbidden();
        $this->post('/translations/notes/add/teacher', ['key' => 'no_such_key', 'body' => 'x'])->assertNotFound();
        $this->assertSame(5, Note::count());

        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'lang' => 'en', 'body' => "  Mine\r\nSecond line "])->assertRedirect();
        $mine = Note::where('user_type', 'translator')->sole();
        $this->assertSame(['title', 'en', "Mine\nSecond line", $this->account->id], [$mine->key, $mine->locale, $mine->body, (int) $mine->user_id]);
    }

    /**
     * What: a note with markup in it shows as the characters that were
     * typed, on the text's page and on the grid's mark.
     * Where: the views notes and note_mark.
     * Why: a note is written by one person and shown to every other, admins
     * included; markup that ran would act as them.
     */
    public function test_a_note_is_shown_as_text_not_as_markup()
    {
        $this->asAdmin();
        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'body' => '<script>alert(1)</script>"><b>bold'])->assertRedirect();

        foreach (['/translations/text/teacher?key=title', '/translations/view/teacher'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('<script>alert(1)</script>')
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertDontSee('"><b>bold', false);
        }
    }

    /**
     * What: only the author changes a note; the author and admins delete
     * it. An application user with the same id as the translator account
     * that wrote the note is not its author.
     * Where: Notes::mayChange(), mayDelete() and wrote(), through NoteController.
     * Why: a note carries its author's name, so nobody else may change what
     * it says; and the two kinds of accounts number their ids separately.
     */
    public function test_only_the_author_changes_a_note_and_admins_can_delete_it()
    {
        $this->actingAsTranslator($this->account);
        $this->post('/translations/notes/add/teacher', ['key' => 'title', 'body' => 'First'])->assertRedirect();
        $note = Note::sole();

        $this->actingAsTranslator($this->translator(username: 'second'));
        $this->put('/translations/notes/' . $note->id, ['body' => 'Changed'])->assertForbidden();
        $this->delete('/translations/notes/' . $note->id)->assertForbidden();

        $this->asAdmin($this->account->id)->put('/translations/notes/' . $note->id, ['body' => 'Changed'])->assertForbidden();
        $this->assertSame('First', $note->fresh()->body);

        $this->actingAsTranslator($this->account)->put('/translations/notes/' . $note->id, ['body' => 'Second'])->assertRedirect();
        $this->assertSame('Second', $note->fresh()->body);

        $this->asAdmin($this->account->id)->delete('/translations/notes/' . $note->id)->assertRedirect();
        $this->assertSame(0, Note::count());
    }

    /**
     * What: the filter lists the keys that have a note on the key or on a
     * text in a shown language, and no others; and a key that is deleted
     * for good loses its notes, while a deleted key keeps them.
     * Where: Notes::onlyNoted() in Finder::pairs(), and Deleter::purge().
     * Why: the filter is how people find the notes left for them, and a note
     * must not outlive the key it is about or go while the key can be restored.
     */
    public function test_the_filter_finds_keys_with_notes_and_a_purged_key_loses_its_notes()
    {
        $this->asAdmin();
        app(Notes::class)->add('teacher', 'title', null, 'On the key');
        app(Notes::class)->add('mixed', 'save', 'de', 'On the German text');
        app(Notes::class)->add('mixed', null, null, 'On the file');

        $found = fn (array $locales) => array_map(
            fn ($keys) => array_map('strval', array_keys($keys)),
            app(Finder::class)->find($locales, ['fi', 'en', 'de'], ['q' => '', 'status' => null, 'missing' => false, 'ai' => false, 'notes' => true, 'by' => null, 'in' => null])['rows'],
        );

        $this->assertSame(['teacher' => ['title']], $found(['fi', 'en']));
        $this->assertSame(['mixed' => ['save'], 'teacher' => ['title']], $found(['fi', 'de']));

        app(Deleter::class)->delete('teacher', 'title');
        $this->assertSame(1, Note::where('key', 'title')->count());

        app(Deleter::class)->purge('teacher', 'title');
        $this->assertSame(0, Note::where('key', 'title')->count());
        $this->assertSame(2, Note::count());
    }

}
