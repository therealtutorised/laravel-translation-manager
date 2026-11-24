<?php 

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Ai\Budget;
use HighSolutions\TranslationManager\Ai\ClaudeProvider;
use HighSolutions\TranslationManager\Ai\TranslationProvider;
use HighSolutions\TranslationManager\Console\CleanCommand;
use HighSolutions\TranslationManager\Console\ImportCommand;
use HighSolutions\TranslationManager\Console\ResetCommand;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Files\LangWriter;
use HighSolutions\TranslationManager\Files\Signatures;
use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Http\Authorize;
use HighSolutions\TranslationManager\Http\RestoreTranslations;
use HighSolutions\TranslationManager\Models\Account;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class ManagerServiceProvider extends ServiceProvider {
	/**
	 * Indicates if loading of the provider is deferred.
	 *
	 * @var bool
	 */
	protected $defer = false;

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->_basicRegister();

        $this->_commandsRegister();        

        $this->_managerRegister();    
    }

    private function _basicRegister() 
    {
        $configPath = __DIR__ . '/../config/translation-manager.php';
        $this->mergeConfigFrom($configPath, 'translation-manager');
        $this->publishes([
            $configPath => config_path('translation-manager.php')
        ], 'config');

        $this->registerGuard();
    }

    /**
     * Translator accounts sign in through a session guard of their own, apart
     * from the application's users. An application may define it itself.
     */
    private function registerGuard()
    {
        $config = $this->app['config'];

        if (!$config->has('auth.guards.' . Account::GUARD)) {
            $config->set('auth.guards.' . Account::GUARD, ['driver' => 'session', 'provider' => Account::GUARD]);
        }
        if (!$config->has('auth.providers.' . Account::GUARD)) {
            $config->set('auth.providers.' . Account::GUARD, ['driver' => 'eloquent', 'model' => Account::class]);
        }
    }

    private function _commandsRegister() 
    {
        foreach($this->commandsList() as $name => $class) {
            $this->initCommand($name, $class);
        }
    }

    protected function commandsList()
    {
        return [
            'reset' => ResetCommand::class,
            'import' => ImportCommand::class,
            'clean' => CleanCommand::class,
        ];
    }

    private function initCommand($name, $class)
    {
        $this->app->singleton("command.translation-manager.{$name}", function($app) use ($class) {
            return new $class($app['translation-manager']);
        });

        $this->commands("command.translation-manager.{$name}");
    }

    private function _managerRegister() 
    {
        $this->app->singleton('translation-manager', function($app) {
            return $app->make(Manager::class);
        });

        $this->app->singleton(Signatures::class, function($app) {
            return new Signatures($app['config']['translation-manager.storage_path']);
        });

        $this->app->singleton(WriteLock::class, function($app) {
            return new WriteLock($app['config']['translation-manager.storage_path']);
        });

        $this->app->singleton(LangFiles::class, function($app) {
            $config = $app['config']['translation-manager'];

            return new LangFiles(
                $app->langPath(),
                new LangWriter,
                $app->make(Signatures::class),
                $config['exclude_langs'] ?? [],
                $config['exclude_groups'] ?? [],
                $config['source_locale'] ?: $app['config']['app.locale'],
            );
        });

        $this->app->singleton(Importer::class);
        $this->app->singleton(Saver::class);

        $this->app->singleton(ContentGroups::class, function($app) {
            $config = $app['config']['translation-manager'];

            return new ContentGroups($config['content_groups'] ?? [], $config['default_content_group'] ?? null);
        });

        // Not shared: every use reads the grant again, so a removed grant takes effect at once.
        $this->app->bind(Access::class);

        // Machine translation for the AI button; an application or a test may bind its own.
        $this->app->bind(TranslationProvider::class, function($app) {
            $config = $app['config']['translation-manager.ai'];

            $cap = fn ($value) => $value === null || $value === '' ? null : (float) $value;
            $budget = new Budget(
                $app['config']['translation-manager.storage_path'],
                $cap($config['budget']['day'] ?? null),
                $cap($config['budget']['month'] ?? null),
                (array) ($config['prices'] ?? []),
            );

            return new ClaudeProvider((string) $config['key'], (string) $config['model'], (string) ($config['context'] ?? ''), (int) ($config['timeout'] ?? 150), $budget);
        });
    }

    /**
	 * Bootstrap the application events.
	 *
     * @param  \Illuminate\Routing\Router  $router
	 * @return void
	 */
	public function boot(Router $router)
	{
        $this->loadViews();
        $this->loadMigrations();
        $this->loadTranslations();
        $this->loadRoutes($router);
        $this->loadRestore();
	}

    /**
     * Check the lang files before every request, only where the tool is switched on.
     */
    protected function loadRestore()
    {
        if ($this->app['config']->get('translation-manager.enabled')) {
            $this->app->make(Kernel::class)->pushMiddleware(RestoreTranslations::class);
        }
    }

    protected function loadViews()
    {
        $viewPath = __DIR__.'/../resources/views';
        $this->loadViewsFrom($viewPath, 'translation-manager');
        $this->publishes([
            $viewPath => resource_path('views/vendor/translation-manager'),
        ], 'views');
    }

    protected function loadMigrations()
    {
        // Where the tool is off, its tables are never created.
        if ($this->app['config']->get('translation-manager.enabled')) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }
    }

    protected function loadTranslations()
    {
        $translationPath = __DIR__.'/../resources/lang';
        $this->loadTranslationsFrom($translationPath, 'translation-manager');
        
        $this->publishes([
            $translationPath => resource_path('lang/vendor/translation-manager'),
        ], 'translations');
    }

    public function loadRoutes($router) {        
        // Where the tool is off, its pages don't exist.
        if (!$this->app['config']->get('translation-manager.enabled')) {
            return;
        }

        // Never behind the application's own sign-in: translators aren't its users, and Authorize sends guests to the tool's page.
        $config = $this->routeConfig();
        $config['middleware'] = array_values(array_diff((array) ($config['middleware'] ?? []), ['auth']));

        // Open to everyone: the sign-in page and the files it needs.
        $router->group($config, function($router) {
            $router->get('/login', 'LoginController@show')->name('translation-manager.login');
            $router->post('/login', 'LoginController@login')->middleware('throttle:30,1')->name('translation-manager.login.submit');
            $router->post('/logout', 'LoginController@logout')->name('translation-manager.logout');
            $router->get('/assets/{path}', 'AssetController@show')->where('path', '[a-z0-9./_-]+')->name('translation-manager.asset');
        });

        $config['middleware'] = array_merge((array) ($config['middleware'] ?? []), [Authorize::class]);
        $admin = Authorize::class . ':admin';

        $router->group($config, function($router) use ($admin) {
            $router->get('/', 'Controller@getIndex')->name('translation-manager.index');
            $router->get('/view/{group?}/{group2?}/{group3?}/{group4?}/{group5?}', 'Controller@getView')->name('translation-manager.view');
            $router->post('/add/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'Controller@postAdd')->name('translation-manager.add');
            $router->post('/edit/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'Controller@postEdit')->name('translation-manager.edit');
            $router->post('/resolve/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'Controller@postResolve')->name('translation-manager.resolve');
            $router->post('/confirm/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'AiController@confirm')->name('translation-manager.confirm');
            // Each request waits for the model and costs money; without a key the controller refuses.
            $router->post('/ai/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'AiController@fill')->middleware('throttle:30,1')->name('translation-manager.ai');
            $router->get('/text/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'PageController@text')->name('translation-manager.text');
            $router->get('/search', 'PageController@search')->name('translation-manager.search');
            $router->get('/changes', 'PageController@changes')->name('translation-manager.changes');
            $router->get('/waiting', 'PageController@waiting')->middleware($admin)->name('translation-manager.waiting');
            $router->post('/import', 'Controller@postImport')->middleware($admin)->name('translation-manager.import');
            $router->get('/translators', 'TranslatorController@index')->middleware($admin)->name('translation-manager.translators');
            $router->post('/translators', 'TranslatorController@store')->middleware($admin)->name('translation-manager.translators.store');
            // A plain id, looked up after Authorize: a model binding would answer 404 or 403 to anyone and tell which ids exist.
            $router->put('/translators/{account}', 'TranslatorController@update')->middleware($admin)->whereNumber('account')->name('translation-manager.translators.update');
            $router->delete('/translators/{account}', 'TranslatorController@destroy')->middleware($admin)->whereNumber('account')->name('translation-manager.translators.destroy');
        });
    }

    private function routeConfig() {
        return $this->app['config']->get('translation-manager.route', []);
    }

	/**
	 * Get the services provided by the provider.
	 *
	 * @return array
	 */
	public function provides()
	{
		return [
            'translation-manager',
            'command.translation-manager.reset',
            'command.translation-manager.import',
            'command.translation-manager.clean',
        ];
	}

}
