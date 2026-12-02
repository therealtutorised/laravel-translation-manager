<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\ManagerServiceProvider;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Models\Change;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;

class AccessTest extends TestCase
{

    protected Account $account;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
            'student' => ['keys' => ['mixed' => ['task_*']]],
        ]);
        $app['config']->set('translation-tool.default_content_group', 'common');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en', 'de'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}'];\n");
            $this->putLang($locale, 'mixed', "<?php\n\nreturn ['save' => 'Save {$locale}', 'task_one' => 'Task', 'other' => 'Other'];\n");
        }
        app(Importer::class)->importAll();

        $this->account = $this->translator();
    }

    /**
     * What: with the tool switched off, none of its routes exist.
     * Where: ManagerServiceProvider::loadRoutes().
     * Why: the tool is off on production; its pages must not answer there.
     */
    public function test_no_routes_when_the_tool_is_off()
    {
        config(['translation-tool.enabled' => false]);
        $router = new Router(app('events'), app());

        (new ManagerServiceProvider(app()))->loadRoutes($router);

        $this->assertCount(0, $router->getRoutes()->getRoutes());
    }

    /**
     * What: nobody signed in gets the tool's sign-in page; an application user
     * who isn't an admin gets 403; admins and translator accounts get in, and
     * only admins open the translators page.
     * Where: the Authorize middleware on every route.
     * Why: the tool writes files that every page shows, and the translators
     * page hands out access.
     */
    public function test_only_admins_and_translators_get_in()
    {
        $this->get('/translations')->assertRedirect('/translations/login');
        $this->getJson('/translations/search')->assertUnauthorized();

        $this->actingAs($this->user('teacher', 3))->get('/translations')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/translations')->assertOk();
        $this->get('/translations/translators')->assertOk();

        // A translator account comes first, even with an admin's session beside it.
        $this->actingAsTranslator($this->account)->get('/translations')->assertOk();
        $this->get('/translations/translators')->assertForbidden();
        $this->post('/translations/translators', ['name' => 'X', 'username' => 'x', 'password' => 'a long password'])->assertForbidden();
    }

    /**
     * What: a translator signs in with their username and password and lands
     * in the tool; a wrong password fails, and after five tries even the
     * right one waits.
     * Where: LoginController and the tool's own guard.
     * Why: translator accounts are the tool's own, and this page is open to
     * anyone who finds it.
     */
    public function test_a_translator_signs_in_and_guessing_is_throttled()
    {
        $this->post('/translations/login', ['username' => 'translator', 'password' => 'a long password'])->assertRedirect('/translations');
        $this->assertAuthenticatedAs($this->account, Account::GUARD);
        $this->assertGuest('web');

        $this->post('/translations/logout');
        $this->assertGuest(Account::GUARD);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/translations/login', ['username' => 'translator', 'password' => 'wrong password'])->assertSessionHasErrors('username');
        }
        $this->post('/translations/login', ['username' => 'translator', 'password' => 'a long password'])->assertSessionHasErrors('username');
        $this->assertGuest(Account::GUARD);
    }

    /**
     * What: a refused text's reason comes in the page's language, and in
     * English when the tool has no texts in that language.
     * Where: LangFileException::text(), which every refused save answers with.
     * Why: translators meet these reasons daily, and a reason they can't
     * read stops their work.
     */
    public function test_a_refused_text_says_why_in_the_pages_language()
    {
        $this->actingAsTranslator($this->account);
        $save = fn () => $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => '<b>Heading</b>']);

        $save()->assertJson(['success' => false, 'msg' => 'Käytä samoja tageja, linkkejä ja tyylejä kuin lähdetekstissä.']);

        app()->setLocale('es');
        $save()->assertJson(['success' => false, 'msg' => 'Use the same tags, links and styles as the source text.']);
    }

    /**
     * What: a username with a space, a password that is too short and a
     * username already in use each come back with the tool's own error text.
     * Where: TranslatorController::validated() and ::messages().
     * Why: the application's validation lang file may lack these rules, and
     * then the admin sees a bare key such as "validation.regex".
     */
    public function test_a_refused_account_gets_the_tools_own_error_texts()
    {
        $this->actingAs($this->user('admin'));

        $this->post('/translations/translators', ['name' => 'Ana', 'username' => 'ana b', 'password' => 'short'])
            ->assertSessionHasErrors([
                'username' => trans('translation-tool::panel.translators.errors.usernameChars'),
                'password' => trans('translation-tool::panel.translators.errors.passwordShort', ['min' => 12]),
            ]);
        $this->post('/translations/translators', ['name' => 'Ana', 'username' => 'translator', 'password' => 'twelve chars!'])
            ->assertSessionHasErrors(['username' => trans('translation-tool::panel.translators.errors.usernameTaken')]);
        $this->assertSame(1, Account::count());
    }

    /**
     * What: an admin creates a translator with a grant on the translators
     * page, the new account signs in, a later save without a password keeps
     * the old one, and a new password ends the session signed in with the old.
     * Where: TranslatorController::store() and ::update(), LoginController::endStaleSession().
     * Why: this page is the only way translators get accounts and access, and
     * a new password is how an admin shuts someone out.
     */
    public function test_an_admin_creates_and_edits_a_translator()
    {
        $this->actingAs($this->user('admin'));
        $this->post('/translations/translators', ['name' => 'Ana', 'username' => 'ana', 'password' => 'twelve chars!', 'locales' => ['de'], 'content_groups' => ['teacher']])
            ->assertRedirect('/translations/translators');
        $ana = Account::where('username', 'ana')->firstOrFail();
        $this->assertSame(['de'], $ana->grant->locales);

        $this->put('/translations/translators/' . $ana->id, ['name' => 'Ana B', 'username' => 'ana', 'locales' => ['de', 'en'], 'content_groups' => ['teacher']])
            ->assertRedirect('/translations/translators');
        $this->assertSame(['de', 'en'], $ana->grant()->first()->locales);

        $this->actingAs($this->user('teacher', 3));
        $this->post('/translations/login', ['username' => 'ana', 'password' => 'twelve chars!'])->assertRedirect('/translations');
        $this->assertSame('Ana B', Auth::guard(Account::GUARD)->user()->name);

        $ana->refresh()->forceFill(['password' => 'a brand new password'])->save();
        Auth::forgetGuards();
        $this->get('/translations')->assertRedirect('/translations/login');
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
        $this->actingAsTranslator($this->account);

        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => 'Heading'])->assertJson(['success' => true]);
        $this->post('/translations/edit/mixed', ['name' => 'en|save', 'value' => 'Store'])->assertJson(['success' => true]);
        $this->assertStringContainsString("'Heading'", $this->lang('en', 'teacher'));

        $this->post('/translations/edit/teacher', ['name' => 'de|title', 'value' => 'Titel'])->assertForbidden();
        $this->post('/translations/edit/mixed', ['name' => 'en|other', 'value' => 'x'])->assertForbidden();
        $this->post('/translations/edit/teacher', ['name' => 'en|title', 'value' => '<b>Heading</b>'])->assertJson(['success' => false]);
        $this->post('/translations/add/mixed', ['keys' => 'task_two'])->assertForbidden();
        $this->post('/translations/import')->assertForbidden();
        $this->put('/translations/translators/' . $this->account->id, ['name' => 'X', 'username' => 'translator', 'locales' => ['de'], 'content_groups' => ['student']])->assertForbidden();

        $this->get('/translations/view/mixed')->assertOk()->assertSee('Store')->assertDontSee('task_one')->assertDontSee('Save de');

        // The change is the account's, apart from any application user with the same id.
        $change = Change::where('action', Change::ACTION_EDIT)->firstOrFail();
        $this->assertSame([$this->account->id, 'translator', 'Translator translator'], [$change->user_id, $change->user_type, $change->user_name]);
    }

}
