<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\ShownLocales;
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
        FakeAudio::$root = $this->scratch . '/audio';
        FakeAudio::$stale = false;
        FakeAudio::$kinds = [];
    }

    protected function mp3(string $content = 'new sound'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sound.mp3', $content);
    }

    protected function send(string $clip, string $locale, array $more = [])
    {
        return $this->postJson('/translations/audio', ['folder' => 'words', 'clip' => $clip, 'locale' => $locale, 'audio' => $this->mp3()] + $more);
    }

    /** The zip a page answers with, moved to the test's scratch folder: a test sends no response, so nothing else removes the file. */
    protected function zip(string $url): \ZipArchive
    {
        $from = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();
        rename($from, $path = $this->scratch . '/' . bin2hex(random_bytes(4)) . '.zip');

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));

        return $zip;
    }

    protected function remove(string $clip, string $locale)
    {
        return $this->deleteJson('/translations/audio', ['folder' => 'words', 'clip' => $clip, 'locale' => $locale]);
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
     * What: a version is a row folded under its clip: the clip's row has
     * the button that opens it and says how many there are, and a box
     * above the table opens them all. The version is labelled "Version",
     * or with the application's own word and sentence when it gives them.
     * A version whose clip the folder lacks is a plain row, and a version
     * in use under a clip that is not in use is marked, so the page can
     * show it when the clips out of use are hidden.
     * Where: AudioController::ordered(), Clip::$kind, the audio view.
     * Why: the versions make a folder's table two or three times as long,
     * so they are out of the way until asked for; but a row folded under a
     * clip that is missing or hidden could never be opened, and a clip in
     * use would be gone from the page.
     */
    public function test_a_version_is_folded_under_its_clip_and_labelled()
    {
        $this->actingAs($this->user('admin'));

        $version = trans('translation-tool::panel.audio.versionTitle');
        $one = trans_choice('translation-tool::panel.audio.versionCount', 1, ['count' => 1]);

        $page = $this->get('/translations/audio?folder=words')->assertOk()
            ->assertSee(trans('translation-tool::panel.audio.allVersions', ['count' => 2]))
            ->assertSeeInOrder(['Apple', 'data-clip="apple"', $one, 'data-under="apple"', 'Pre-apple', $version], false);
        $this->assertSame(2, substr_count($page->getContent(), 'data-under='));
        $this->assertSame(2, substr_count($page->getContent(), 'tm-audio-fold"'));
        // Only "pre-old" is in use under a clip that is not.
        $this->assertSame(1, preg_match_all('/<tr class="[^"]*tm-audio-under-unused[^"]*"\s+data-under="old"/', $page->getContent()));
        $this->assertSame(1, substr_count($page->getContent(), 'tm-audio-under-unused'));

        $this->assertSame(2, substr_count($page->getContent(), e($version)));

        // The application's own word takes the place of "Version": only "pre-old" keeps the tool's.
        FakeAudio::$kinds = ['pre-apple' => ['Small', 'Recorded for the small ones.']];
        $page = $this->get('/translations/audio?folder=words')->assertOk()
            ->assertSeeInOrder(['Pre-apple', 'title="Recorded for the small ones."', 'Small'], false);
        $this->assertSame(1, substr_count($page->getContent(), e($version)));

        // "pre-lamp" is a version of a clip the folder lacks: nothing is folded, and nothing offers to open it.
        $this->get('/translations/audio?folder=attic')->assertOk()
            ->assertSee('Pre-lamp')
            ->assertDontSee('data-under=', false)
            ->assertDontSee('tm-audio-fold"', false)
            ->assertDontSee('tm-audio-kind', false)
            ->assertDontSee('tm-audio-all-versions', false)
            ->assertDontSee('id="tm-audio-versions"', false);
    }

    /**
     * What: a clip that something plays but nobody can get to is labelled
     * "Not in any test" and counts for the tick box that hides the clips not
     * in use; a clip nothing plays keeps "Not used"; the folder menu marks
     * the folder the application names as out of reach, and no other.
     * Where: the audio view, with Clip::$reachable and
     * AudioSource::unreachableFolders().
     * Why: without the label such a clip looks live, and people record and
     * check audio that no one will ever hear.
     */
    public function test_a_clip_nobody_can_reach_is_labelled_and_its_folder_is_marked()
    {
        $this->actingAs($this->user('admin'));

        $label = trans('translation-tool::panel.audio.unreachable');
        $unused = trans('translation-tool::panel.audio.unused');
        $hideOne = trans_choice('translation-tool::panel.audio.hideUnused', 1, ['count' => 1]);

        $this->get('/translations/audio?folder=attic')->assertOk()
            ->assertSeeInOrder(['Box', $label])
            ->assertSee($hideOne)
            ->assertSee("Attic ({$label})")
            ->assertDontSee("Words ({$label})")
            ->assertDontSee($unused);

        $this->get('/translations/audio?folder=words')->assertOk()
            ->assertSeeInOrder(['Old', $unused])
            ->assertSee($hideOne)
            ->assertDontSee('tm-audio-unreachable');
    }

    /**
     * What: a file the application plays by a fixed name is labelled so,
     * and only that one; it is not counted among the clips out of use.
     * Where: Clip::$fixed, the audio view.
     * Why: for such a file nothing in the data says whether it is still
     * played, so a row without a label would claim more than is known.
     */
    public function test_a_file_played_by_its_name_is_labelled_as_one()
    {
        $this->actingAs($this->user('admin'));
        $fixed = trans('translation-tool::panel.audio.fixed');

        $page = $this->get('/translations/audio?folder=attic')->assertOk()
            ->assertSeeInOrder(['bell.mp3', $fixed])
            ->assertSee(trans_choice('translation-tool::panel.audio.hideUnused', 1, ['count' => 1]));
        $this->assertSame(1, substr_count($page->getContent(), 'tm-audio-fixed'));

        $this->get('/translations/audio?folder=words')->assertOk()->assertDontSee('tm-audio-fixed');
    }

    /**
     * What: when a delete takes a clip's last file and the application no
     * longer lists the clip, the answer still says the cell has no file.
     * Where: AudioController::state().
     * Why: a clip that is listed only for its files vanishes with the last
     * one; without a word about it the cell would keep its play button for
     * a file that is gone.
     */
    public function test_a_clip_that_goes_with_its_last_file_is_answered_as_empty()
    {
        $this->actingAs($this->user('admin'));
        FakeAudio::$files['echo.mp3|fi'] = 'echo';

        $answer = $this->deleteJson('/translations/audio', ['folder' => 'attic', 'clip' => 'echo.mp3', 'locale' => 'fi'])->assertOk();

        $this->assertSame(['echo.mp3' => ['url' => null, 'differs' => false]], $answer->json('clips'));
        $this->get('/translations/audio?folder=attic')->assertOk()->assertDontSee('echo.mp3');
    }

    /**
     * What: a cell is marked as missing where the application says its
     * clip ought to have a file, and nowhere else: not in the other empty
     * cells, and not in a language the person has hidden. The column says
     * how many, and a box shows only those clips. An upload to the cell
     * takes the mark away.
     * Where: Clip::$missing, the audio view.
     * Why: most empty cells are not gaps (items without sound, tasks in
     * one language); if all of them look alike, the files that really are
     * missing are not found.
     */
    public function test_a_missing_file_is_marked_only_where_the_application_expects_one()
    {
        $this->actingAs($this->user('admin'));
        // "old" is played by nothing; "pear" gets its first file, in Finnish.
        FakeAudio::$files += ['old|fi' => 'old sound', 'pear|fi' => 'pear'];

        $gaps = fn ($response) => preg_match_all('/<td class="[^"]*tm-audio-cell-gap[^"]*">\s*(?:<div class="tm-audio-text".*?<\/div>\s*)?<span[^>]*tm-audio-gap/s', $response->getContent());

        // "pre-apple" and "pear" lack English. German, "old" and "title" are empty too, and expected nowhere.
        $page = $this->get('/translations/audio?folder=words')->assertOk();
        $this->assertSame(2, $gaps($page));
        $this->assertSame(2, substr_count($page->getContent(), 'tm-audio-row-gap'));
        $page->assertSee(trans_choice('translation-tool::panel.audio.onlyMissing', 2, ['count' => 2]));
        $page->assertSee(trans_choice('translation-tool::panel.audio.missingCount', 2, ['count' => 2]));

        // An upload fills one of the two.
        $this->send('pear', 'en')->assertOk();
        $this->assertSame(1, $gaps($this->get('/translations/audio?folder=words')));

        // English hidden: its gap is not shown, and no box is offered for it.
        $cookie = $this->post('/translations/languages', ['locales' => ['fi', 'de']])->assertRedirect()->getCookie(ShownLocales::COOKIE);
        $page = $this->withCookie($cookie->getName(), $cookie->getValue())->get('/translations/audio?folder=words')->assertOk();
        $this->assertSame(0, $gaps($page));
        $page->assertDontSee('tm-audio-only-missing');
    }

    /**
     * What: the column of a language in which the folder has no file is
     * hidden behind a box that names it; a language that has a file, or
     * lacks one that is expected, keeps its column, and so does every
     * column of a folder without any file.
     * Where: the audio view.
     * Why: a folder is often recorded in a few of the tool's languages,
     * and the empty columns push the ones in use off the screen; but the
     * first file of a new language must still have a place to be put.
     */
    public function test_the_columns_of_languages_without_audio_are_hidden_until_asked_for()
    {
        $this->actingAs($this->user('admin'));
        $box = fn (string $list) => trans('translation-tool::panel.audio.allLanguages', ['list' => $list]);
        $silent = fn ($response) => preg_match_all('/<th class="tm-audio-silent">\s*(\w+)/', $response->getContent(), $found) ? $found[1] : [];

        // Finnish and English have files; German has none, and its cells are still on the page.
        $page = $this->get('/translations/audio?folder=words')->assertOk()->assertSee($box('de'));
        $this->assertSame(['de'], $silent($page));
        $this->assertSame(6, preg_match_all('/<td class="[^"]*tm-audio-silent[^"]*">/', $page->getContent()));
        $this->assertSame(6, preg_match_all('/data-clip="[^"]+" data-locale="de"/', $page->getContent()));

        // Its first file brings the column back.
        $this->send('pear', 'de')->assertOk();
        $page = $this->get('/translations/audio?folder=words')->assertOk()->assertDontSee('tm-audio-all-languages');
        $this->assertSame([], $silent($page));

        // English has no file left but one is expected there: the column stays.
        FakeAudio::$files = ['apple|fi' => 'apple'];
        $page = $this->get('/translations/audio?folder=words')->assertOk()->assertSee($box('de'));
        $this->assertSame(['de'], $silent($page));

        // A folder without any file hides nothing.
        $this->assertSame([], $silent($this->get('/translations/audio?folder=attic')->assertOk()->assertDontSee('tm-audio-all-languages')));
    }

    /**
     * What: when the application says its "in no test" label may be wrong,
     * the audio page warns admins, and nobody else; without that word
     * there is no warning.
     * Where: AudioController::index() with
     * AudioSource::reachabilityStale(), the audio view.
     * Why: "Not in any test" follows the application's code; after that
     * code changes, people would trust a label that nothing stands behind,
     * and only an admin can send a developer to look.
     */
    public function test_admins_are_warned_when_the_application_doubts_its_in_no_test_label()
    {
        $warning = trans('translation-tool::panel.audio.stale');

        $this->actingAs($this->user('admin'))->get('/translations/audio?folder=words')->assertOk()->assertDontSee($warning);

        FakeAudio::$stale = true;
        $this->get('/translations/audio?folder=words')->assertOk()->assertSee($warning);
        $this->get('/translations/audio')->assertOk()->assertSee($warning);

        $this->actingAsTranslator($this->translator(['en'], [Access::AUDIO_GROUP], 'sound'));
        $this->get('/translations/audio?folder=words')->assertOk()->assertDontSee($warning);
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

    /**
     * What: a file changed in the tool is on the list of audio waiting to be
     * moved until an admin marks the list as moved, and is on it again after
     * a new change. The mark covers what the page showed: a file changed
     * while the page was open stays listed. The mark is a line of the
     * change log.
     * Where: Audio\Waiting::lines() and ::markMoved(),
     * AudioWaitingController::index() and ::moved().
     * Why: people copy the files to the other server by this list; a file
     * that drops off it too early never gets there.
     */
    public function test_a_changed_file_waits_until_it_is_marked_as_moved()
    {
        $this->actingAs($this->user('admin'));
        $this->send('apple', 'fi')->assertOk();

        $page = $this->get('/translations/audio/waiting')->assertOk()->assertSee('words/fi/apple.mp3');
        $this->assertSame(1, preg_match('/name="up_to" value="(\d+)"/', $page->getContent(), $found));
        $this->get('/translations/audio/waiting/changed')->assertOk()->assertContent("words/fi/apple.mp3\n");

        // Someone changes another file while the page is open.
        $this->send('pear', 'fi')->assertOk();

        $this->post('/translations/audio/waiting', ['up_to' => $found[1]])->assertRedirect('/translations/audio/waiting');
        $this->get('/translations/audio/waiting')->assertOk()->assertDontSee('words/fi/apple.mp3')->assertSee('words/fi/pear.mp3');

        $mark = Change::where('action', Change::ACTION_AUDIO_MOVED)->sole();
        $this->assertSame([$found[1], '1', 'Admin'], [$mark->key, $mark->new_value, $mark->user_name]);
        $this->get('/translations/changes')->assertOk()->assertSee(trans('translation-tool::panel.actions.audio_moved'));

        $this->send('apple', 'fi')->assertOk();
        $this->get('/translations/audio/waiting/changed')->assertOk()->assertContent("words/fi/apple.mp3\nwords/fi/pear.mp3\n");
    }

    /**
     * What: a deleted file is in the list of deleted files and neither in
     * the list of files to copy nor in the zip, also when it was changed
     * first. A file that was put in the tool but is gone from the server,
     * and a file whose place steps out of the files' folder, are in no list
     * and are marked on the page.
     * Where: Audio\Waiting::files(), AudioWaitingController::changed(),
     * ::deleted() and ::zip().
     * Why: a copy by a file list removes nothing, so the deleted files need
     * a list of their own; and a list that names a file the server lacks
     * stops the copy.
     */
    public function test_a_deleted_file_is_listed_apart_and_is_not_in_the_zip()
    {
        $this->actingAs($this->user('admin'));

        $this->send('pear', 'fi')->assertOk();
        $this->send('apple', 'en')->assertOk();
        $this->remove('apple', 'en')->assertOk();
        $this->remove('apple', 'fi')->assertOk();

        $this->get('/translations/audio/waiting/changed')->assertOk()->assertContent("words/fi/pear.mp3\n");
        $this->get('/translations/audio/waiting/deleted')->assertOk()->assertContent("words/en/apple.mp3\nwords/fi/apple.mp3\n");

        $zip = $this->zip('/translations/audio/waiting/zip');
        $this->assertSame([1, 'words/fi/pear.mp3', 'new sound'], [$zip->numFiles, $zip->getNameIndex(0), $zip->getFromIndex(0)]);
        $zip->close();

        // The file is taken from the server by other means than the tool, and the application misplaces another.
        unset(FakeAudio::$files['pear|fi']);
        $this->send('old', 'fi')->assertOk();

        $this->get('/translations/audio/waiting/changed')->assertOk()->assertContent('');
        $this->get('/translations/audio/waiting/zip')->assertNotFound();
        $this->get('/translations/audio/waiting')->assertOk()
            ->assertSee(trans('translation-tool::panel.audioWaiting.missing'))
            ->assertSee(trans('translation-tool::panel.audioWaiting.unknown'))
            // The mark would take these two off the list as well, and its question says so.
            ->assertSee(trans_choice('translation-tool::panel.audioWaiting.confirmLeft', 2))
            ->assertDontSee('../old.mp3');
    }

    /**
     * What: the page of audio waiting to be moved, its lists, its zip and
     * its mark are refused to a translator, also one with the Audio group,
     * and do not exist where audio is switched off.
     * Where: the admin middleware on the routes, AudioWaitingController::waiting().
     * Why: the lists name the server's files and the mark empties the list
     * that others move the files by.
     */
    public function test_the_audio_waiting_to_be_moved_is_for_admins_only()
    {
        $this->actingAs($this->user('admin'));
        $this->send('apple', 'fi')->assertOk();
        $line = Change::sole()->id;

        $all = fn () => [
            $this->get('/translations/audio/waiting'),
            $this->get('/translations/audio/waiting/changed'),
            $this->get('/translations/audio/waiting/deleted'),
            $this->get('/translations/audio/waiting/zip'),
            $this->post('/translations/audio/waiting', ['up_to' => $line]),
        ];

        $this->actingAsTranslator($this->translator(['fi'], ['teacher', Access::AUDIO_GROUP]));
        foreach ($all() as $response) {
            $response->assertForbidden();
        }
        $this->get('/translations/audio')->assertOk()->assertDontSee('audio/waiting');

        $this->actingAsTranslator(null)->actingAs($this->user('admin'));
        config(['translation-tool.audio.source' => null]);
        foreach ($all() as $response) {
            $response->assertNotFound();
        }

        $this->assertSame(1, Change::count());
    }

    /**
     * What: the zip of a folder holds every file the folder has, in every
     * language, each at its place in the servers' layout, and is refused to
     * a translator, also one with the Audio group. A folder the source does
     * not list has no zip.
     * Where: AudioController::zip(), Audio\Archive::download(), the admin
     * middleware on the route.
     * Why: a folder is copied to another server by this zip; a file left
     * out stays old there, and the zip gives every language at once, which
     * a translator account must not get.
     */
    public function test_a_folders_zip_holds_every_file_and_is_for_admins_only()
    {
        $this->actingAs($this->user('admin'));

        $zip = $this->zip('/translations/audio/zip?folder=words');
        $names = array_map(fn ($index) => $zip->getNameIndex($index), range(0, $zip->numFiles - 1));
        $this->assertEqualsCanonicalizing(['words/fi/apple.mp3', 'words/fi/pre-apple.mp3', 'words/en/apple.mp3'], $names);
        $this->assertSame('old apple en', $zip->getFromName('words/en/apple.mp3'));
        $zip->close();

        $this->get('/translations/audio/zip?folder=other')->assertNotFound();
        $this->get('/translations/audio?folder=words')->assertOk()->assertSee('audio/zip?folder=words');

        $this->actingAsTranslator($this->translator(['en'], ['teacher', Access::AUDIO_GROUP]));
        $this->get('/translations/audio/zip?folder=words')->assertForbidden();
        $this->get('/translations/audio?folder=words')->assertOk()->assertDontSee('audio/zip');
    }

    /**
     * What: on a file's page and on a text's own page, a cell whose key has
     * a clip shows the clip's buttons to an admin, and to a translator with
     * the Audio group: change only in the account's languages, and no
     * delete. A translator without the group sees no sign of audio.
     * Where: Audio\KeyClips::of(), the cell view, the grid and text views.
     * Why: the buttons change files the application plays to its users, so
     * beside the texts they follow the same rights as on the audio page,
     * and an account that was not given audio must not find it here.
     */
    public function test_a_cell_shows_its_clips_buttons_only_to_people_with_audio()
    {
        FakeAudio::$files['title|en'] = 'title en';
        // A cell says in "data-can" what its buttons may do: "c" change, "d" delete.
        $count = fn ($response, string $can) => substr_count($response->getContent(), 'data-can="' . $can . '"');

        $this->actingAs($this->user('admin'));
        $page = $this->get('/translations/view/teacher')->assertOk()
            ->assertSee('data-clip="title"', false)
            ->assertSee('/clips/title-en.mp3')
            ->assertSee('tm-audio-show', false);
        $this->assertSame(3, $count($page, 'cd'));
        $this->get('/translations/text/teacher?key=title')->assertOk()->assertSee('data-clip="title"', false);

        $this->actingAsTranslator($this->translator(['en'], ['teacher'], 'plain'));
        $this->get('/translations/view/teacher')->assertOk()->assertSee('Title en')->assertDontSee('tm-audio', false)->assertDontSee('/clips/title-en.mp3');
        $this->get('/translations/text/teacher?key=title')->assertOk()->assertSee('Title en')->assertDontSee('tm-audio', false);

        $this->actingAsTranslator($this->translator(['en'], ['teacher', Access::AUDIO_GROUP], 'sound'));
        $page = $this->get('/translations/view/teacher')->assertOk()->assertSee('data-clip="title"', false)->assertSee('/clips/title-en.mp3');
        // The account's own language may be changed; the other languages it sees are played only. Nothing may be deleted.
        $this->assertSame([1, 0, 0], [$count($page, 'c'), $count($page, 'cd'), $count($page, 'd')]);
        $this->assertGreaterThan(0, $count($page, ''));
    }

}
