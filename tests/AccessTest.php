<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\ManagerServiceProvider;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Routing\Router;

class AccessTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-manager.content_groups', [
            'teacher' => ['files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
            'student' => ['keys' => ['mixed' => ['task_*']]],
        ]);
        $app['config']->set('translation-manager.default_content_group', 'common');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en', 'de'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}'];\n");
            $this->putLang($locale, 'mixed', "<?php\n\nreturn ['save' => 'Save {$locale}', 'task_one' => 'Task', 'other' => 'Other'];\n");
        }
        app(Importer::class)->importAll();

        Grant::create(['user_id' => 2, 'locales' => ['en'], 'content_groups' => ['teacher']]);
    }

    /**
     * What: with the tool switched off, none of its routes exist.
     * Where: ManagerServiceProvider::loadRoutes().
     * Why: the tool is off on production; its pages must not answer there.
     */
    public function test_no_routes_when_the_tool_is_off()
    {
        config(['translation-manager.enabled' => false]);
        $router = new Router(app('events'), app());

        (new ManagerServiceProvider(app()))->loadRoutes($router);

        $this->assertCount(0, $router->getRoutes()->getRoutes());
    }

    /**
     * What: only admins and translators with a grant get in; any other
     * signed-in user, and a translator without a grant, gets 403.
     * Where: the Authorize middleware on every route.
     * Why: the tool writes files that every page shows.
     */
    public function test_only_admins_and_granted_translators_get_in()
    {
        $this->actingAs($this->user('teacher', 3))->get('/translations')->assertForbidden();
        $this->actingAs($this->user('translator', 4))->get('/translations')->assertForbidden();
        $this->actingAs($this->user('translator', 2))->get('/translations')->assertOk();
        $this->actingAs($this->user('admin'))->get('/translations')->assertOk();
    }

    /**
     * What: a translator edits only their languages and content groups, a
     * listed key of a mixed file follows its list, markup the source text
     * lacks is refused, and import, grants and keys outside the grant are closed.
     * Where: Controller and Service (edit, add, view), Saver's checks, the
     * admin routes.
     * Why: outside translators must not change texts they weren't hired for.
     */
    public function test_a_translator_is_held_to_their_grant()
    {
        $this->actingAs($this->user('translator', 2));

        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);
        $this->post('/translations/edit/mixed', ['name' => 'en|save', 'value' => 'Store'])->assertJson(['success' => true]);
        $this->assertStringContainsString("'Heading'", $this->lang('en', 'teacher'));

        $this->post('/translations/edit/teacher', ['name' => 'de|title', 'value' => 'Titel'])->assertForbidden();
        $this->post('/translations/edit/mixed', ['name' => 'en|other', 'value' => 'x'])->assertForbidden();
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => '<b>Heading</b>'])->assertJson(['success' => false, 'msg' => 'Use the same tags, links and styles as the source text.']);
        $this->post('/translations/add/mixed', ['keys' => 'task_two'])->assertForbidden();
        $this->post('/translations/import')->assertForbidden();
        $this->post('/translations/grants', ['user_id' => 2, 'locales' => ['de'], 'content_groups' => ['student']])->assertForbidden();

        $this->get('/translations/view/mixed')->assertOk()->assertSee('Store')->assertDontSee('task_one')->assertDontSee('Save de');
    }

}
