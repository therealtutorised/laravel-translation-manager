<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Service;
use HighSolutions\TranslationManager\ShownLocales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class PagesTest extends TestCase
{

    protected Account $account;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['label' => 'Teacher', 'files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
            'student' => ['label' => 'Student', 'keys' => ['mixed' => ['task_*']]],
        ]);
        $app['config']->set('translation-tool.default_content_group', 'common');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}'];\n");
            $this->putLang($locale, 'mixed', "<?php\n\nreturn ['save' => 'Save {$locale}', 'task_one' => 'Task {$locale}'];\n");
            $this->putLang($locale, 'ääni', "<?php\n\nreturn ['level' => 'Level {$locale}'];\n");
        }
        app(Importer::class)->importAll();

        $this->account = $this->translator();
    }

    /**
     * What: a search finds a key by the full key a page shows ("mixed.save"),
     * hands its words to the page script that marks them, and a translator
     * never finds keys outside their content groups.
     * Where: PageController::search(), Finder and the layout.
     * Why: search spans every file, so it must apply the same grant as the
     * grid; the words come from the URL and land inside a script.
     */
    public function test_search_finds_full_keys_and_keeps_to_the_grant()
    {
        $this->actingAs($this->user('admin'))->get('/translations/search?q=mixed.save')
            ->assertOk()->assertSee('Save en')->assertDontSee('Task en')->assertSee('"mark":"mixed.save"', false);
        $this->get('/translations/search?q=' . urlencode('</script><b>'))->assertOk()->assertDontSee('"mark":"</script>', false);

        $this->actingAsTranslator($this->account);
        $this->get('/translations/search?q=en')->assertOk()->assertSee('Title en')->assertSee('Save en')->assertDontSee('Task en')->assertDontSee('Level en');
        $this->get('/translations/search?q=mixed.task_one')->assertOk()->assertDontSee('Task en');
    }

    /**
     * What: a search result names the content group of its key, also for
     * a file whose keys sit in several groups, and someone who sees one
     * group only gets no label.
     * Where: the search and grid views, ContentGroups::of().
     * Why: search mixes the content groups, and the group tells where a
     * text appears; a wrong label would send a translator to the wrong place.
     */
    public function test_a_search_result_names_its_content_group()
    {
        $label = fn (string $name) => '<small class="tm-in text-muted" title="' . e(trans('translation-tool::panel.filters.in')) . '">' . $name . '</small>';

        $this->actingAs($this->user('admin'))->get('/translations/search?q=mixed.save')
            ->assertOk()->assertSee($label('Teacher'), false)->assertDontSee($label('Student'), false);
        $this->get('/translations/search?q=en')
            ->assertOk()->assertSee($label('Student'), false)->assertSee($label('common'), false);

        $this->actingAsTranslator($this->account);
        $this->get('/translations/search?q=en')->assertOk()->assertSee('Save en')->assertDontSee('class="tm-in', false);
    }

    /**
     * What: a page has the same number of "tm-live" blocks whatever its
     * filters are, for an admin and for a translator; the filters form and
     * the page body carry the names the page script looks for.
     * Where: the search, show, filters and layout views.
     * Why: live search fetches the page of the new filters and swaps the
     * blocks in by their place. A block that is there for one filter and
     * not for another would put results in the wrong place, or send every
     * search back to a full page load.
     */
    public function test_a_page_keeps_its_live_blocks_whatever_the_filters()
    {
        $blocks = function (string $url) {
            $html = $this->get($url)->assertOk()->assertSee('id="tm-page"', false)->assertSee('tm-live-filters', false)->getContent();

            return preg_match_all('/class="[^"]*(?<![\w-])tm-live(?![\w-])[^"]*"/', $html);
        };
        $same = function (array $urls) use ($blocks) {
            $counts = array_map($blocks, $urls);
            $this->assertGreaterThan(1, $counts[0]);
            $this->assertCount(1, array_unique($counts), implode(' ', $urls));
        };

        $this->actingAs($this->user('admin'));
        $same(['/translations/search', '/translations/search?q=en', '/translations/search?q=nothing-has-this', '/translations/search?status=conflict&missing=1']);
        $same(['/translations/view/mixed', '/translations/view/mixed?in=student', '/translations/view/mixed?status=conflict', '/translations/view/mixed?by=user:99']);

        $this->actingAsTranslator($this->account);
        $same(['/translations/search', '/translations/search?q=en', '/translations/search?q=nothing-has-this']);
        $same(['/translations/view/teacher', '/translations/view/teacher?missing=1', '/translations/view/teacher?status=conflict']);
    }

    /**
     * What: a search longer than the server takes comes back with the tool's
     * own error text.
     * Where: Finder::filters().
     * Why: the application's validation lang file may lack the rule, and
     * then the page shows a bare key such as "validation.max.string".
     */
    public function test_a_search_that_is_too_long_gets_the_tools_own_error_text()
    {
        $this->actingAs($this->user('admin'))->get('/translations/search?q=' . str_repeat('a', 201))
            ->assertSessionHasErrors(['q' => 'Haussa voi olla enintään 200 merkkiä.']);
    }

    /**
     * What: a translator's change log leaves out keys outside their groups,
     * and only admins open the "waiting for a commit" list.
     * Where: PageController::changes() and ::waiting().
     * Why: the log shows old and new texts, and the waiting list every
     * uncommitted text of the app.
     */
    public function test_change_log_and_waiting_list_follow_access()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);
        $this->post('/translations/edit/mixed', ['name' => 'en|task_one', 'value' => 'Exercise'])->assertJson(['success' => true]);
        $this->get('/translations/waiting')->assertOk()->assertSee('lang/en/teacher.php')->assertSee('Exercise');

        $this->actingAsTranslator($this->account);
        $this->get('/translations/changes')->assertOk()->assertSee('Heading')->assertDontSee('Exercise');
        $this->get('/translations/waiting')->assertForbidden();
    }

    /**
     * What: the waiting list shows a changed text as the old text over the
     * new one with the changed word marked, and names a text that version
     * control lacks as new.
     * Where: PageController::waiting(), the waiting view and TextDiff.
     * Why: the person who commits the lang files reads this list to see
     * what the commit will change.
     */
    public function test_the_waiting_list_marks_what_changed()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading en'])->assertJson(['success' => true]);
        $this->post('/translations/add/mixed', ['keys' => 'task_two']);
        $this->post('/translations/edit/mixed', ['name' => 'en|task_two', 'value' => 'Second'])->assertJson(['success' => true]);

        $this->get('/translations/waiting')->assertOk()
            ->assertSee('<div class="tm-was"><span class="tm-word">Title</span> en</div>', false)
            ->assertSee('<div class="tm-now"><span class="tm-word">Heading</span> en</div>', false)
            ->assertSee(trans('translation-tool::panel.waiting.new'))
            ->assertSee('<div class="tm-now">Second</div>', false);
    }

    /**
     * What: the history of a text leaves out what the tool did by itself
     * after a deploy, says how many lines that is, and lists them when the
     * reader asks.
     * Where: PageController::text(), Change::BOOKKEEPING and the text view.
     * Why: the tool logs a line per deploy for every waiting text; in the
     * history they buried the edits and read as texts going missing.
     */
    public function test_a_texts_history_shows_the_tools_own_lines_only_when_asked()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);

        // A deploy resets the file, and the next request writes the text back.
        $this->putLang('en', 'teacher', "<?php\n\nreturn ['title' => 'Title en'];\n");
        $restored = trans('translation-tool::panel.actions.restore');

        $this->get('/translations/text/teacher?key=title')->assertOk()
            ->assertSee(trans('translation-tool::panel.actions.edit'))
            ->assertDontSee($restored)
            ->assertSee(trans('translation-tool::panel.text.showTool', ['count' => 1]));
        $this->get('/translations/text/teacher?key=title&all=1')->assertOk()->assertSee($restored);
    }

    /**
     * What: the change log leaves out what the tool did by itself after a
     * deploy and lists it when the reader ticks the box; the edits show
     * either way.
     * Where: PageController::changes(), Change::BOOKKEEPING and the changes
     * view.
     * Why: the tool logs a line per deploy for every waiting text; in the
     * log of every file they buried the edits people came to read.
     */
    public function test_the_change_log_shows_the_tools_own_lines_only_when_asked()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);

        // A deploy resets the file, and the next request writes the text back.
        $this->putLang('en', 'teacher', "<?php\n\nreturn ['title' => 'Title en'];\n");
        $edited = trans('translation-tool::panel.actions.edit');
        $restored = trans('translation-tool::panel.actions.restore');

        $this->get('/translations/changes')->assertOk()
            ->assertSee($edited)
            ->assertDontSee($restored)
            ->assertDontSee('name="all" value="1" checked', false);
        $this->get('/translations/changes?all=1')->assertOk()
            ->assertSee($edited)
            ->assertSee($restored)
            ->assertSee('name="all" value="1" checked', false);
    }

    /**
     * What: with the `timezone` setting, the change log and the line under
     * a text show a time in that time zone; without it, in the
     * application's.
     * Where: Service::time(), the change log rows and Service::changedLine().
     * Why: an application may keep UTC, and a time that is hours off makes
     * people doubt which edit they are looking at.
     */
    public function test_times_on_the_pages_follow_the_timezone_setting()
    {
        $this->travelTo(Carbon::parse('2026-01-10 23:30:00'));
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);

        $this->get('/translations/changes')->assertOk()->assertSee('10-01-2026 23:30');

        config(['translation-tool.timezone' => 'Europe/Helsinki']);

        $this->get('/translations/changes')->assertOk()->assertSee('11-01-2026 01:30')->assertDontSee('10-01-2026 23:30');
        $this->assertSame('Admin · 11-01-2026 01:30', app(Service::class)->changedLine('Admin', now()));
        // The waiting list's summary tells the oldest change in the same time zone.
        $this->get('/translations/waiting')->assertOk()->assertSee(trans('translation-tool::panel.index.oldest', ['date' => '11-01-2026 01:30']));
    }

    /**
     * What: once a text waits for a commit, an admin sees the number in the
     * top bar of every page and the date of the oldest change on the front
     * page; a translator sees neither.
     * Where: Service::waitingSummary() and ::page(), the layout.
     * Why: the texts reach production only when someone copies the lang
     * files to version control, and nothing else tells that a copy is due.
     */
    public function test_admins_see_how_many_texts_wait_for_a_commit_on_every_page()
    {
        $this->actingAs($this->user('admin'))->get('/translations/changes')->assertOk()->assertDontSee('tm-waiting');

        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);

        $this->get('/translations/changes')->assertOk()->assertSee('<span class="badge tm-waiting"', false);
        $this->get('/translations')->assertSee(trans('translation-tool::panel.index.oldest', ['date' => now()->format('d-m-Y')]));
        $this->assertSame(1, app(Service::class)->waitingSummary()['count']);

        $this->actingAsTranslator($this->account);
        $this->get('/translations/changes')->assertOk()->assertDontSee('tm-waiting');
    }

    /**
     * What: the admins' link to the application opens in the application's
     * own tab only when its address is on this site; any other address gets
     * a new tab with "noopener".
     * Where: the top bar in super_layout.blade.php.
     * Why: a page on another host that is opened without "noopener" gets a
     * handle on the tool's tab and could send it to a page of its own.
     */
    public function test_the_link_to_the_application_uses_its_tab_only_on_this_site()
    {
        $this->actingAs($this->user('admin'));

        foreach (['/app', 'http://localhost/app'] as $here) {
            config(['translation-tool.back_url' => $here]);
            $this->get('/translations')->assertSee('href="' . $here . '" target="translation-site">', false);
        }

        // A backslash after the first slash is read as a second slash by browsers.
        foreach (['https://other.example/app', '//other.example/app', '/\\other.example/app', 'http://localhost.other.example/app'] as $elsewhere) {
            config(['translation-tool.back_url' => $elsewhere]);
            $this->get('/translations')->assertSee('href="' . $elsewhere . '" target="_blank" rel="noopener">', false);
        }
    }

    /**
     * What: every page renders for an admin, a file name with "ä" opens, the
     * link to the application opens in the application's tab, and the asset
     * route serves only its listed files.
     * Where: the routes, views and AssetController.
     * Why: the pages have no other test, and the asset route takes a path
     * from the URL.
     */
    public function test_every_page_renders_and_assets_stay_listed()
    {
        $this->actingAs($this->user('admin'));
        config(['translation-tool.back_url' => '/app']);
        $this->get('/translations')->assertSee('href="/app" target="translation-site"', false);

        foreach (['/translations', '/translations/view/mixed?in=student', '/translations/view/' . rawurlencode('ääni'), '/translations/search?status=published',
            '/translations/text/teacher?key=title', '/translations/changes', '/translations/waiting', '/translations/translators', '/translations/changes?by=user:1'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/translations/assets/js/jquery-3.7.1.min.js')->assertOk();
        $this->actingAsTranslator(null);
        Auth::guard('web')->logout();
        $this->get('/translations/login')->assertOk();
        $this->get('/translations/assets/js/../../../composer.json')->assertNotFound();
    }

    /**
     * What: an admin's choice of languages narrows the grid's columns, the
     * "missing" filter and the change log; another admin in the same
     * browser keeps every language; the start page still counts a conflict
     * in a hidden language and its link lists it; and with the source
     * language hidden every key is still listed, with its AI fill button.
     * Where: PageController::languages() and ::changes(), ShownLocales,
     * Service::locales() and ::gridLocales(), Finder, Controller::getIndex().
     * Why: the choice decides what every page with texts shows. A key or
     * a conflict that went missing with a hidden language would never get
     * translated or settled.
     */
    public function test_a_language_choice_hides_columns_but_no_key_and_no_conflict()
    {
        // Swedish has one key only, so every other key lacks a Swedish text.
        $this->putLang('sv', 'mixed', "<?php\n\nreturn ['save' => 'Save sv'];\n");
        app(Importer::class)->importAll();

        $this->actingAs($this->user('admin'));
        $this->get('/translations/view/teacher?missing=1')->assertOk()->assertSee('Title en');

        // A conflict in Swedish: a text saved here, then another one in the file.
        $this->post('/translations/edit/mixed', ['name' => 'sv|save', 'value' => 'Spara'])->assertJson(['success' => true]);
        $this->putLang('sv', 'mixed', "<?php\n\nreturn ['save' => 'Lagra'];\n");
        app(Importer::class)->importAll();
        $this->get('/translations/changes')->assertOk()->assertSee('Spara');

        // A code the tool doesn't know is left out.
        $this->choose(['fi', 'en', 'xx']);

        $this->get('/translations/view/mixed')->assertOk()
            ->assertSee('data-locale="fi"', false)->assertSee('data-locale="en"', false)->assertDontSee('data-locale="sv"', false);
        $this->get('/translations/view/teacher?missing=1')->assertOk()->assertDontSee('Title en');
        // The change log follows the choice too: the Swedish edit is left out.
        $this->get('/translations/changes')->assertOk()->assertDontSee('Spara');
        $this->get('/translations')->assertOk()->assertSee('1 avaimessa on ristiriita.');
        // Its link lists the conflict, in the hidden language too.
        $this->get('/translations/search?status=conflict')->assertOk()->assertSee('data-locale="sv"', false)->assertSee('Lagra');

        // Swedish alone: the source column goes, and the key Swedish lacks is still there to translate, with its AI button.
        $this->choose(['sv']);
        config(['translation-tool.ai.key' => 'a-test-key']);
        $this->get('/translations/view/teacher')->assertOk()
            ->assertSee('data-locale="sv"', false)->assertDontSee('data-locale="fi"', false)->assertSee('data-key="teacher.title"', false)->assertSee('tm-ai-fill', false);

        $this->actingAs($this->user('admin', 2))->get('/translations/view/mixed')->assertOk()->assertSee('data-locale="fi"', false);
    }

    /**
     * What: a translator's choice hides languages of their grant, the
     * source language too; it can't show a language outside the grant, and
     * an admin's choice in the same browser doesn't apply to the translator.
     * Where: the `languages` route, ShownLocales and Service::locales().
     * Why: the choice comes from the browser. It may only narrow what the
     * grant gives, and a translator must not inherit another person's.
     */
    public function test_a_translators_language_choice_stays_inside_the_grant()
    {
        $this->putLang('sv', 'teacher', "<?php\n\nreturn ['title' => 'Title sv'];\n");
        app(Importer::class)->importAll();

        // The session holds an application admin too, with a choice of Swedish alone.
        $this->actingAs($this->user('admin'));
        $this->choose(['sv']);
        $this->get('/translations/view/teacher')->assertOk()->assertSee('data-locale="sv"', false)->assertDontSee('data-locale="en"', false);

        $this->actingAsTranslator($this->account)->actingAs($this->user('admin'));
        $this->get('/translations/view/teacher')->assertOk()
            ->assertSee('data-locale="fi"', false)->assertSee('data-locale="en"', false)->assertDontSee('data-locale="sv"', false);

        // The grant has English; Swedish is asked for and not given.
        $this->choose(['en', 'sv']);
        $this->get('/translations/view/teacher')->assertOk()
            ->assertSee('data-locale="en"', false)->assertDontSee('data-locale="fi"', false)->assertDontSee('data-locale="sv"', false);

        // A cookie written by hand gets no further.
        $this->withCookie(ShownLocales::COOKIE, json_encode(['translator:' . $this->account->id => ['en', 'sv']]));
        $this->get('/translations/view/teacher')->assertOk()->assertSee('data-locale="en"', false)->assertDontSee('data-locale="sv"', false);
    }

    /**
     * What: `lang` narrows the history on a text's page to one language,
     * and a language the person has hidden is not given: the page then
     * lists the history of the shown languages.
     * Where: PageController::text() and the text view.
     * Why: the history shows old and new texts and the value comes from
     * the URL, so it may only narrow what the page would list anyway.
     */
    public function test_a_texts_history_narrows_to_one_shown_language()
    {
        $this->actingAs($this->user('admin'));

        // Two edits per language: the first text of each is then in the history only.
        foreach (['fi|title' => ['Otsikko', 'Otsake'], 'en|title' => ['Heading', 'Header']] as $name => $values) {
            foreach ($values as $value) {
                $this->post('/translations/edit/teacher', ['name' => $name, 'value' => $value])->assertJson(['success' => true]);
            }
        }

        $this->get('/translations/text/teacher?key=title')->assertOk()->assertSee('Otsikko')->assertSee('Heading');
        $this->get('/translations/text/teacher?key=title&lang=fi')->assertOk()
            ->assertSee('<option value="fi" selected', false)->assertSee('Otsikko')->assertDontSee('Heading');

        $this->choose(['fi']);
        $this->get('/translations/text/teacher?key=title&lang=en')->assertOk()->assertSee('Otsikko')->assertDontSee('Heading');
    }

    /**
     * What: with a language chosen, the history counts and lists only that
     * language's lines of the tool, and the language menu keeps those lines
     * shown.
     * Where: PageController::text() and the text view.
     * Why: the two filters of the history share one list; a count taken
     * from every language would promise lines the narrowed list lacks.
     */
    public function test_a_texts_history_filters_work_together()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);

        // A deploy resets the file, and the next request writes the text back: one line of the tool, in English.
        $this->putLang('en', 'teacher', "<?php\n\nreturn ['title' => 'Title en'];\n");
        $count = trans('translation-tool::panel.text.showTool', ['count' => 1]);

        $this->get('/translations/text/teacher?key=title&lang=en')->assertOk()->assertSee($count);
        $this->get('/translations/text/teacher?key=title&lang=fi')->assertOk()->assertDontSee($count);
        $this->get('/translations/text/teacher?key=title&lang=en&all=1')->assertOk()
            ->assertSee(trans('translation-tool::panel.actions.restore'))
            ->assertSee('<input type="hidden" name="all" value="1">', false);
    }

    /**
     * Save a choice of shown languages as the signed-in person, and keep
     * the cookie for the next requests, as a browser would.
     */
    protected function choose(array $locales): void
    {
        $cookie = $this->post('/translations/languages', ['locales' => $locales])->assertRedirect()->getCookie(ShownLocales::COOKIE);
        $this->withCookie(ShownLocales::COOKIE, $cookie->getValue());
    }

}
