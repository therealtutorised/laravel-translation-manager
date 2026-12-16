<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\LoginController;
use HighSolutions\TranslationManager\ManagerServiceProvider;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{

    // Migrates once per run (the provider loads the migrations) and rolls each test back.
    use RefreshDatabase;

    /** @var string A scratch folder per test for lang files and the tool's own files. */
    protected $scratch;

    protected function getPackageProviders($app)
    {
        return [ManagerServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        // The web middleware encrypts cookies, which needs an app key.
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));

        $this->scratch = sys_get_temp_dir() . '/translation-manager-' . bin2hex(random_bytes(6));
        mkdir($this->scratch . '/lang', 0777, true);

        $app->useLangPath($this->scratch . '/lang');
        $app['config']->set('app.locale', 'fi');
        // The pages follow the application's language, like the tests' own trans() calls.
        $app['config']->set('translation-tool.page_language.default', null);
        $app['config']->set('translation-tool.enabled', true);
        $app['config']->set('translation-tool.storage_path', $this->scratch . '/storage');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The application decides who is an admin.
        Gate::define('translation-manager.admin', fn ($user) => $user->role === 'admin');
    }

    protected function user(string $role, int $id = 1): User
    {
        return (new User)->forceFill(['id' => $id, 'name' => ucfirst($role), 'role' => $role]);
    }

    /**
     * A translator account with a grant, or none when both lists are empty.
     */
    protected function translator(array $locales = ['en'], array $contentGroups = ['teacher'], string $username = 'translator'): Account
    {
        $account = Account::create(['name' => 'Translator ' . $username, 'username' => $username, 'password' => 'a long password']);

        if ($locales || $contentGroups) {
            Grant::create(['account_id' => $account->id, 'locales' => $locales, 'content_groups' => $contentGroups]);
        }

        return $account;
    }

    /**
     * Sign a translator in to the tool's guard for the next requests,
     * leaving the application's own user as it is.
     */
    protected function actingAsTranslator(?Account $account): static
    {
        Auth::forgetGuards();
        if ($account) {
            Auth::guard(Account::GUARD)->setUser($account);
            $this->withSession([LoginController::PASSWORD_KEY => LoginController::passwordMark($account)]);
        }

        return $this;
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->scratch);

        parent::tearDown();
    }

    /**
     * Write a lang file the way a deploy would: behind the tool's back.
     */
    protected function putLang(string $locale, string $group, string $code): string
    {
        $path = $this->scratch . "/lang/{$locale}/{$group}.php";
        $exists = is_file($path);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $code);

        // Signatures see whole seconds, so a rewrite in the same second gets a later time.
        if ($exists) {
            touch($path, filemtime($path) + 5);
        }

        return $path;
    }

    protected function lang(string $locale, string $group): string
    {
        return file_get_contents($this->scratch . "/lang/{$locale}/{$group}.php");
    }

}
