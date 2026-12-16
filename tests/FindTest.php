<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Find\FindTranslator;
use HighSolutions\TranslationManager\Find\KeyCode;
use HighSolutions\TranslationManager\Find\Marker;
use HighSolutions\TranslationManager\Http\FindMode;
use HighSolutions\TranslationManager\Importer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;

class FindTest extends TestCase
{

    /** @var string|null  What a job running inside a request saw. */
    public static $inJob;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['label' => 'Teacher', 'files' => ['teacher']],
            'tests' => ['label' => 'Tests', 'files' => ['exam']],
        ]);
        $app['config']->set('translation-tool.find', ['missing_keys' => true, 'skip_content_groups' => ['tests'], 'skip_except' => ['exams'], 'skip_except_keys' => ['exam' => ['next', 'help_*']], 'except' => ['export/*']]);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('mail.default', 'array');
    }

    protected function defineRoutes($router)
    {
        $texts = fn () => [
            'title' => __('teacher.title'),
            'pupils' => trans_choice('teacher.pupils', 3, ['count' => 3]),
            'branch' => __('teacher.menu'),
            'missing' => __('teacher.nothing'),
            'missing exam' => __('exam.nothing'),
            'no file' => __('nofile.nothing'),
            'has' => [Lang::has('teacher.title'), Lang::has('teacher.nothing')],
            'required' => validator(['name' => ''], ['name' => 'required'])->errors()->first('name'),
            'empty' => __('teacher.empty'),
            'package' => __('translation-tool::panel.title'),
            'exam' => __('exam.word'),
            'exam button' => __('exam.next'),
            'exam help' => __('exam.help_1'),
            'active' => FindMode::active(),
        ];

        $router->middleware('web')->group(function ($router) use ($texts) {
            $router->get('/texts', $texts);
            $router->get('/export/file', $texts);
            $router->get('/exams', $texts);
            $router->post('/exams', $texts);
            $router->get('/page', fn () => '<html><body><p>' . __('teacher.title') . '</p></body></html>');
            $router->get('/cache', function () {
                Cache::put('label', __('teacher.title'), 60);
                Cache::put('labels', ['menu' => __('teacher.menu')], 60);
                Cache::put('count', 5, 60);

                return ['label' => __('teacher.title')];
            });
            $router->get('/job', function () {
                dispatch(function () {
                    FindTest::$inJob = __('teacher.title');
                });

                return ['after' => __('teacher.title')];
            });
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}', 'pupils' => '{1} :count pupil|[2,*] :count pupils', 'menu' => ['home' => 'Home {$locale}'], 'empty' => ''];\n");
            $this->putLang($locale, 'exam', "<?php\n\nreturn ['word' => 'Word {$locale}', 'next' => 'Next {$locale}', 'help_1' => 'Help {$locale}'];\n");
        }
        $this->putLang('fi', 'validation', "<?php\n\nreturn ['required' => 'Fill in :attribute'];\n");
        app(Importer::class)->importAll();
        self::$inJob = null;
    }

    protected function coded(string $text): bool
    {
        return KeyCode::strip($text) !== $text;
    }

    /**
     * What: a code comes off again without a trace, two keys never share
     * one here, and a text with "|" carries the code on every part.
     * Where: KeyCode.
     * Why: saves rely on strip() to keep codes out of the lang files, and a
     * plural text shows only one of its parts.
     */
    public function test_a_code_comes_off_again_and_sits_on_every_plural_part()
    {
        $text = 'Tallenna muutokset';
        $this->assertSame($text, KeyCode::strip(KeyCode::add($text, 'teacher.save')));
        $this->assertNotSame(KeyCode::of('teacher.save'), KeyCode::of('teacher.title'));

        $code = KeyCode::of('teacher.pupils');
        foreach (explode('|', KeyCode::add('{1} :count pupil|[2,*] :count pupils', 'teacher.pupils')) as $part) {
            $this->assertStringEndsWith($code, $part);
        }
    }

    /**
     * What: texts carry codes only while the session has find mode on; an
     * empty text, a package's text, a skipped content group and an excepted
     * path are left alone; the Keys language shows the key; and afterwards
     * the application has its own translator back.
     * Where: FindMode, FindTranslator, Marker and FindController::mode().
     * Why: find mode changes every text the application writes, so it must
     * reach nothing outside the requests it is meant for.
     */
    public function test_texts_carry_codes_only_in_find_mode()
    {
        $this->actingAs($this->user('admin'));

        $plain = $this->get('/texts')->json();
        $this->assertSame('Title fi', $plain['title']);
        $this->assertNull($plain['active']);
        $this->get('/page')->assertDontSee('find.js');

        $this->postJson('/translations/find/mode', ['mode' => 'texts'])->assertJson(['mode' => 'texts']);
        $found = $this->get('/texts')->json();

        $this->assertSame('Title fi' . KeyCode::of('teacher.title'), $found['title']);
        $this->assertSame('3 pupils' . KeyCode::of('teacher.pupils'), $found['pupils']);
        $this->assertSame(['home' => 'Home fi' . KeyCode::of('teacher.menu.home')], $found['branch']);
        $this->assertSame('', $found['empty']);
        $this->assertFalse($this->coded($found['package']));
        $this->assertSame('Word fi', $found['exam']);
        $this->assertSame($plain, $this->get('/export/file')->json());
        $this->get('/page')->assertSee('find.js')->assertSee('data-tm-base="/translations"', false);

        $this->assertNotInstanceOf(FindTranslator::class, app('translator'));

        $this->postJson('/translations/find/mode', ['mode' => 'keys']);
        $this->assertSame('teacher.title' . KeyCode::of('teacher.title'), $this->get('/texts')->json('title'));

        $this->postJson('/translations/find/mode', ['mode' => 'off'])->assertJson(['mode' => null]);
        $this->assertSame($plain, $this->get('/texts')->json());
    }

    /**
     * What: with `find.missing_keys` on, a key shown as itself because its
     * text is missing carries its code too, unless it is of no lang file or
     * of a skipped content group;
     * has() and the validator, which tell a missing text by getting the key
     * back, still work.
     * Where: FindTranslator::get()/has() and Marker::missing()/addMissing().
     * Why: a missing text is the one a translator most needs to open, and
     * the framework's own checks must not take a coded key for a text.
     */
    public function test_a_missing_text_shows_its_key_with_a_code()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/find/mode', ['mode' => 'texts']);
        $found = $this->get('/texts')->json();
        $code = KeyCode::of('teacher.nothing');

        $this->assertSame('teacher.nothing' . $code, $found['missing']);
        $this->assertSame('exam.nothing', $found['missing exam']);
        $this->assertSame('nofile.nothing', $found['no file']);
        $this->assertSame([true, false], $found['has']);
        $this->assertSame('Fill in name' . KeyCode::of('validation.required'), $found['required']);

        // The list an application sends to the browser gets the same keys added.
        $this->assertSame(
            ['teacher.title' => 'Title', 'teacher.nothing' => 'teacher.nothing' . $code],
            app(Marker::class)->addMissing(['teacher.title' => 'Title'], ['teacher.title', 'teacher.nothing', 'exam.nothing', 'validation.custom']),
        );

        // Off, as it is by default, a missing key comes back as itself: application code may compare the two.
        config(['translation-tool.find.missing_keys' => false]);
        $this->assertSame('teacher.nothing', $this->get('/texts')->json('missing'));
    }

    /**
     * What: on a page load of a path the application lists, a skipped
     * content group's texts get codes after all; on every other path and
     * on a POST they stay plain.
     * Where: FindMode::handle() and Marker::skipping().
     * Why: the same texts are safe to code on a page that only shows them
     * and unsafe where code cuts or compares them.
     */
    public function test_a_skipped_group_gets_codes_on_listed_paths()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/find/mode', ['mode' => 'texts']);

        $listed = $this->get('/exams')->json();
        $this->assertSame('Word fi' . KeyCode::of('exam.word'), $listed['exam']);
        $this->assertSame('exam.nothing' . KeyCode::of('exam.nothing'), $listed['missing exam']);
        $this->assertSame('Word fi', $this->get('/texts')->json('exam'));
        // A request that sends something may compare it with the texts.
        $this->assertSame('Word fi', $this->post('/exams')->json('exam'));
    }

    /**
     * What: a listed key of a skipped group carries its code on every
     * request, by its name or by a pattern, while the other keys of that
     * group stay plain.
     * Where: Marker::skips() with the setting find.skip_except_keys.
     * Why: a button or an instruction among test texts is only shown, so it
     * can be opened from the page; the texts beside it are cut or compared
     * and must never get a code.
     */
    public function test_listed_keys_of_a_skipped_group_get_codes_everywhere()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/find/mode', ['mode' => 'texts']);

        $page = $this->get('/texts')->json();
        $this->assertSame('Next fi' . KeyCode::of('exam.next'), $page['exam button']);
        $this->assertSame('Help fi' . KeyCode::of('exam.help_1'), $page['exam help']);
        $this->assertSame('Word fi', $page['exam']);

        // Also where something is sent: a listed key is never cut or compared.
        $sent = $this->post('/exams')->json();
        $this->assertSame('Next fi' . KeyCode::of('exam.next'), $sent['exam button']);
        $this->assertSame('Word fi', $sent['exam']);
    }

    /**
     * What: only admins and translators can switch find mode on, and a
     * session that carries the switch without that access gets plain texts.
     * Where: the find routes behind Authorize, and FindMode::applies().
     * Why: the switch lives in the session, which outlasts an account's access.
     */
    public function test_find_mode_needs_access_to_the_tool()
    {
        $this->postJson('/translations/find/mode', ['mode' => 'texts'])->assertUnauthorized();

        $this->actingAs($this->user('teacher'));
        $this->postJson('/translations/find/mode', ['mode' => 'texts'])->assertForbidden();

        $this->withSession([FindMode::SESSION => FindMode::TEXTS]);
        $this->assertSame('Title fi', $this->get('/texts')->json('title'));
        $this->get('/page')->assertDontSee('find.js')->assertSessionMissing(FindMode::SESSION);
    }

    /**
     * What: a job that runs inside a find-mode request (a sync queue) and an
     * outgoing mail get texts without codes.
     * Where: FindMode::pause()/resume() on the queue events, and CleanMail.
     * Why: jobs and mail make things for other people: stored files, PDFs, letters.
     */
    public function test_jobs_and_mail_get_no_codes()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/find/mode', ['mode' => 'texts']);

        $after = $this->get('/job')->json('after');
        $this->assertSame('Title fi', self::$inJob);
        $this->assertTrue($this->coded($after));

        Mail::raw('Body' . KeyCode::of('teacher.title'), fn ($message) => $message->to('reader@example.com')->subject($after));
        $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('Title fi', $mail->getSubject());
        $this->assertSame('Body', $mail->getTextBody());
    }

    /**
     * What: a text with a code that a find-mode request caches doesn't stay
     * in the cache, alone or inside an array; other cached values do.
     * Where: FindMode::cached() on the cache's "written" event.
     * Why: the cache is shared, so the next person would be served the coded text.
     */
    public function test_a_coded_text_does_not_stay_in_the_cache()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/find/mode', ['mode' => 'texts']);

        $this->assertTrue($this->coded($this->get('/cache')->json('label')));
        $this->assertNull(Cache::get('label'));
        $this->assertNull(Cache::get('labels'));
        $this->assertSame(5, Cache::get('count'));

        $this->postJson('/translations/find/mode', ['mode' => 'off']);
        $this->get('/cache');
        $this->assertSame('Title fi', Cache::get('label'));
    }

    /**
     * What: a text pasted from a find-mode page is saved without its code,
     * and the answer names the key, language, text and code for the page.
     * Where: Saver::saveMany() and Controller::postEdit().
     * Why: a code in a lang file would reach every user and version control.
     */
    public function test_a_save_removes_codes()
    {
        $this->actingAs($this->user('admin'));

        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading' . KeyCode::of('teacher.title')])
            ->assertJson(['success' => true, 'find' => ['key' => 'teacher.title', 'locale' => 'en', 'value' => 'Heading', 'code' => KeyCode::of('teacher.title')]]);

        $this->assertFalse($this->coded($this->lang('en', 'teacher')));
        $this->assertStringContainsString("'Heading'", $this->lang('en', 'teacher'));
    }

    /**
     * What: the list of a page's texts shows a translator only keys of their
     * content groups, in the order asked, and a lone key outside them doesn't open.
     * Where: FindController::texts().
     * Why: the page sends whatever codes it holds; the grant decides what is shown.
     */
    public function test_a_pages_texts_keep_to_the_grant()
    {
        $title = KeyCode::number('teacher.title');
        $pupils = KeyCode::number('teacher.pupils');
        $word = KeyCode::number('exam.word');

        $this->actingAsTranslator($this->translator());
        $this->get("/translations/find/texts?codes={$pupils},{$word},{$title},123")
            ->assertOk()->assertSeeInOrder(['<strong>pupils</strong>', '<strong>title</strong>'], false)->assertSee('Title en')->assertDontSee('Word en');
        $this->get("/translations/find/texts?codes={$word}")->assertOk()->assertDontSee('Word en');
        // A code that names no key and one outside the grant look the same to a translator.
        $this->assertSame(
            $this->get("/translations/find/texts?codes={$word}")->viewData('hidden'),
            $this->get('/translations/find/texts?codes=123')->viewData('hidden'),
        );
        $this->get("/translations/find/texts?codes={$title}")->assertRedirect('/translations/text/teacher?key=title');
    }

    /**
     * What: an admin who opens a deleted key from a page gets its name, a
     * line that it was deleted in the tool and a link to the deleted keys;
     * a key deleted for good is named too, without the link.
     * Where: FindController::texts() and the find view.
     * Why: the page shows the bare key, and "not known to the tool yet"
     * would have the admin wait for a deploy that never brings the key.
     */
    public function test_an_admin_is_told_that_a_clicked_key_was_deleted()
    {
        $url = '/translations/find/texts?codes=' . KeyCode::number('teacher.title');
        $link = 'class="tm-file-link" href="' . route('translation-manager.deleted') . '"';

        $this->actingAs($this->user('admin'))->postJson('/translations/delete/teacher', ['key' => 'title'])->assertJson(['success' => true]);
        $this->get($url)->assertOk()->assertSee('teacher.<strong>title</strong>', false)
            ->assertSee(trans('translation-tool::panel.find.deleted'))->assertSee($link, false)->assertViewHas('unknown', 0);

        // Deleted for good: nothing is left to restore, so no link.
        $this->post('/translations/purge/teacher', ['key' => 'title']);
        $this->get($url)->assertOk()->assertSee('teacher.<strong>title</strong>', false)
            ->assertSee(trans('translation-tool::panel.find.purged'))->assertDontSee($link, false)->assertViewHas('unknown', 0);
    }

    /**
     * What: a translator who opens a deleted key of their own content group
     * sees no key name and no link, only the count of texts that can't be
     * shown, the same as for a code that names no key.
     * Where: FindController::texts() and the find view.
     * Why: the count must not answer guesses about keys, and a translator
     * can't restore a key anyway.
     */
    public function test_a_translator_learns_nothing_about_a_deleted_key()
    {
        $this->actingAs($this->user('admin'))->postJson('/translations/delete/teacher', ['key' => 'title'])->assertJson(['success' => true]);

        $this->actingAsTranslator($this->translator());
        $this->get('/translations/find/texts?codes=' . KeyCode::number('teacher.title'))->assertOk()
            ->assertDontSee('<strong>title</strong>', false)->assertDontSee(route('translation-manager.deleted'))
            ->assertSee(trans_choice('translation-tool::panel.find.hidden', 1, ['count' => 1]))
            ->assertViewHas('hidden', 1)->assertViewHas('deleted', []);
        $this->get('/translations/find/texts?codes=123')->assertViewHas('hidden', 1)->assertViewHas('deleted', []);
    }

    /**
     * What: the tool's pages, the sign-in page too, may be framed only by
     * pages of the same site.
     * Where: FrameAncestors on both route groups.
     * Why: the side panel frames the tool; any other site framing it could trick a click.
     */
    public function test_the_tools_pages_allow_framing_by_the_same_site_only()
    {
        $this->get('/translations/login')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $this->actingAs($this->user('admin'))->get('/translations')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
    }

}
