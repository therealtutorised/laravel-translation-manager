<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Account;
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
     * What: every page renders for an admin, a file name with "ä" opens, the
     * link to the application opens a new tab, and the asset route serves
     * only its listed files.
     * Where: the routes, views and AssetController.
     * Why: the pages have no other test, and the asset route takes a path
     * from the URL.
     */
    public function test_every_page_renders_and_assets_stay_listed()
    {
        $this->actingAs($this->user('admin'));
        config(['translation-tool.back_url' => '/app']);
        $this->get('/translations')->assertSee('href="/app" target="_blank"', false);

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

}
