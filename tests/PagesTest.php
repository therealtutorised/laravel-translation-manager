<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Grant;

class PagesTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-manager.content_groups', [
            'teacher' => ['label' => 'Teacher', 'files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
            'student' => ['label' => 'Student', 'keys' => ['mixed' => ['task_*']]],
        ]);
        $app['config']->set('translation-manager.default_content_group', 'common');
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

        Grant::create(['user_id' => 2, 'locales' => ['en'], 'content_groups' => ['teacher']]);
    }

    /**
     * What: a search finds a key by the full key a page shows ("mixed.save"),
     * and a translator never finds keys outside their content groups.
     * Where: PageController::search() and Finder.
     * Why: search spans every file, so it must apply the same grant as the grid.
     */
    public function test_search_finds_full_keys_and_keeps_to_the_grant()
    {
        $this->actingAs($this->user('admin'))->get('/translations/search?q=mixed.save')
            ->assertOk()->assertSee('Save en')->assertDontSee('Task en');

        $this->actingAs($this->user('translator', 2));
        $this->get('/translations/search?q=en')->assertOk()->assertSee('Title en')->assertSee('Save en')->assertDontSee('Task en')->assertDontSee('Level en');
        $this->get('/translations/search?q=mixed.task_one')->assertOk()->assertDontSee('Task en');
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

        $this->actingAs($this->user('translator', 2));
        $this->get('/translations/changes')->assertOk()->assertSee('Heading')->assertDontSee('Exercise');
        $this->get('/translations/waiting')->assertForbidden();
    }

    /**
     * What: every page renders for an admin, a file name with "ä" opens, and
     * the asset route serves only its listed files.
     * Where: the routes, views and AssetController.
     * Why: the pages have no other test, and the asset route takes a path
     * from the URL.
     */
    public function test_every_page_renders_and_assets_stay_listed()
    {
        $this->actingAs($this->user('admin'));

        foreach (['/translations', '/translations/view/mixed?in=student', '/translations/view/' . rawurlencode('ääni'), '/translations/search?status=published',
            '/translations/text/teacher?key=title', '/translations/changes', '/translations/waiting', '/translations/grants'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/translations/assets/js/jquery-3.7.1.min.js')->assertOk();
        $this->get('/translations/assets/js/../../../composer.json')->assertNotFound();
    }

}
