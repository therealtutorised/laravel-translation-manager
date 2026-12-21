<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use Illuminate\Http\UploadedFile;

class AudioTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.audio.source', FakeAudio::class);
        $app['config']->set('translation-tool.content_groups', ['teacher' => ['label' => 'Teacher', 'files' => ['teacher']]]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The tool knows a language once a lang file of it exists.
        foreach (['fi', 'en', 'de'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}'];\n");
        }
        app(Importer::class)->importAll();

        FakeAudio::$files = ['apple|fi' => 'old apple', 'pre-apple|fi' => 'old apple', 'apple|en' => 'old apple en'];
    }

    protected function mp3(string $content = 'new sound'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sound.mp3', $content);
    }

    protected function send(string $clip, string $locale, array $more = [])
    {
        return $this->postJson('/translations/audio', ['folder' => 'words', 'clip' => $clip, 'locale' => $locale, 'audio' => $this->mp3()] + $more);
    }

    /**
     * What: without a source the audio page does not exist; with one it opens
     * for admins and for translator accounts that have the Audio group, and
     * is refused to an account without it. The group shows a clip's text
     * only when the account may see the text's key.
     * Where: AudioController::source() and ::texts(), Access::hasAudio(),
     * the audio view.
     * Why: the page changes files that the application plays to its users,
     * so it is off until an application asks for it and closed to accounts
     * that were not given it.
     */
    public function test_the_audio_page_is_for_admins_and_accounts_with_the_audio_group()
    {
        config(['translation-tool.audio.source' => null]);
        $this->actingAs($this->user('admin'))->get('/translations/audio')->assertNotFound();
        $this->send('apple', 'fi')->assertNotFound();

        config(['translation-tool.audio.source' => FakeAudio::class]);
        $this->get('/translations/audio?folder=words')->assertOk()->assertSee('Apple')->assertSee('/clips/apple-fi.mp3');

        $this->actingAsTranslator($this->translator(['en'], ['teacher'], 'plain'));
        $this->get('/translations/audio')->assertForbidden();
        $this->send('apple', 'en')->assertForbidden();

        $this->actingAsTranslator($this->translator(['en'], ['teacher', Access::AUDIO_GROUP], 'sound'));
        $this->get('/translations/audio?folder=words')->assertOk()->assertSee('Apple')->assertSee('Title en');

        // The Audio group alone opens the clips, not the text of a key outside the account's content groups.
        $this->actingAsTranslator($this->translator(['en'], [Access::AUDIO_GROUP], 'clips'));
        $this->get('/translations/audio?folder=words')->assertOk()->assertSee('Apple')->assertDontSee('Title en')->assertDontSee('Text from the application');

        $this->assertSame('old apple en', FakeAudio::$files['apple|en']);
    }

    /**
     * What: a translator with the Audio group puts a file to a clip in a
     * language of the account, and is refused in every other language, also
     * the source language the account can see. The change is logged under
     * the translator's name.
     * Where: AudioController::store(), Access::canChangeAudio().
     * Why: an account's languages are its whole right to change anything;
     * audio must not be a way around them.
     */
    public function test_a_translator_changes_audio_only_in_the_accounts_languages()
    {
        $this->actingAsTranslator($this->translator(['en'], [Access::AUDIO_GROUP]));

        $this->send('apple', 'fi')->assertForbidden();
        $this->send('apple', 'de')->assertForbidden();
        $this->assertSame('old apple', FakeAudio::$files['apple|fi']);
        $this->assertArrayNotHasKey('apple|de', FakeAudio::$files);

        $this->send('apple', 'en')->assertOk()->assertJsonPath('clips.apple.url', '/clips/apple-en.mp3');
        $this->assertSame('new sound', FakeAudio::$files['apple|en']);

        $line = Change::sole();
        $this->assertSame([Change::AUDIO_PREFIX . 'words', 'apple', 'en', Change::ACTION_AUDIO, 'Translator translator'], [$line->group, $line->key, $line->locale, $line->action, $line->user_name]);
    }

    /**
     * What: a translator can't delete a clip's file, not even in a language
     * of the account; an admin can, and the delete is logged.
     * Where: the admin middleware on the delete route, AudioController::destroy().
     * Why: nothing keeps a copy of a deleted file.
     */
    public function test_only_admins_delete_a_clips_file()
    {
        $delete = fn () => $this->deleteJson('/translations/audio', ['folder' => 'words', 'clip' => 'apple', 'locale' => 'en']);

        $this->actingAsTranslator($this->translator(['en'], [Access::AUDIO_GROUP]));
        $delete()->assertForbidden();
        $this->assertArrayHasKey('apple|en', FakeAudio::$files);

        $this->actingAsTranslator(null)->actingAs($this->user('admin'));
        $delete()->assertOk()->assertJsonPath('clips.apple.url', null);
        $this->assertArrayNotHasKey('apple|en', FakeAudio::$files);
        $this->assertSame(Change::ACTION_AUDIO_DELETE, Change::sole()->action);
    }

    /**
     * What: an upload with the "versions" tick puts the same file to the
     * clip and to its versions, one log line each; without the tick only the
     * clip changes, and the answer marks the version as differing.
     * Where: AudioController::store() and ::state().
     * Why: a version is the same recording until someone gives it its own;
     * a version left behind would play the old audio where it is used.
     */
    public function test_an_upload_reaches_the_versions_only_when_asked()
    {
        $this->actingAs($this->user('admin'));

        $this->send('apple', 'fi', ['versions' => '1'])->assertOk()
            ->assertJsonPath('clips.apple.url', '/clips/apple-fi.mp3')
            ->assertJsonPath('clips.pre-apple.differs', false);
        $this->assertSame(['new sound', 'new sound'], [FakeAudio::$files['apple|fi'], FakeAudio::$files['pre-apple|fi']]);
        $this->assertEqualsCanonicalizing(['apple', 'pre-apple'], Change::pluck('key')->all());

        $this->postJson('/translations/audio', ['folder' => 'words', 'clip' => 'apple', 'locale' => 'fi', 'audio' => $this->mp3('newer sound')])
            ->assertOk()->assertJsonPath('clips.pre-apple.differs', true);
        $this->assertSame(['newer sound', 'new sound'], [FakeAudio::$files['apple|fi'], FakeAudio::$files['pre-apple|fi']]);
        $this->assertSame(3, Change::count());
    }

    /**
     * What: a file that is not an mp3 is refused with the tool's own text,
     * and nothing is saved or logged.
     * Where: the upload rule in AudioController::store().
     * Why: the file lands in a place the application serves to everyone.
     */
    public function test_a_file_that_is_not_mp3_is_refused()
    {
        $this->actingAs($this->user('admin'));

        $this->postJson('/translations/audio', ['folder' => 'words', 'clip' => 'apple', 'locale' => 'fi', 'audio' => UploadedFile::fake()->createWithContent('page.html', '<script>1</script>')])
            ->assertStatus(422)->assertJsonPath('errors.audio.0', trans('translation-tool::panel.audio.errors.type'));

        $this->assertSame('old apple', FakeAudio::$files['apple|fi']);
        $this->assertSame(0, Change::count());
    }

    /**
     * What: a clip, a folder or a language that the source or the tool does
     * not list is refused, and nothing is saved.
     * Where: AudioController::target().
     * Why: the ids come from the request; only what the application itself
     * listed may reach its code that writes files.
     */
    public function test_a_clip_the_source_does_not_list_is_refused()
    {
        $this->actingAs($this->user('admin'));
        $before = FakeAudio::$files;

        $this->send('../secret', 'fi')->assertNotFound();
        $this->postJson('/translations/audio', ['folder' => 'other', 'clip' => 'apple', 'locale' => 'fi', 'audio' => $this->mp3()])->assertNotFound();
        $this->send('apple', 'xx')->assertNotFound();

        $this->assertSame($before, FakeAudio::$files);
        $this->assertSame(0, Change::count());
    }

}
