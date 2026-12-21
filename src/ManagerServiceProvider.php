<?php 

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Ai\Budget;
use HighSolutions\TranslationManager\Ai\ClaudeProvider;
use HighSolutions\TranslationManager\Ai\TranslationProvider;
use HighSolutions\TranslationManager\Audio\AudioSource;
use HighSolutions\TranslationManager\Console\CleanCommand;
use HighSolutions\TranslationManager\Console\ImportCommand;
use HighSolutions\TranslationManager\Console\ResetCommand;
use HighSolutions\TranslationManager\Files\Failures;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Files\LangWriter;
use HighSolutions\TranslationManager\Files\Signatures;
use HighSolutions\TranslationManager\Files\WriteLock;
use HighSolutions\TranslationManager\Find\CleanMail;
use HighSolutions\TranslationManager\Find\Marker;
use HighSolutions\TranslationManager\Http\Authorize;
use HighSolutions\TranslationManager\Http\FindMode;
use HighSolutions\TranslationManager\Http\FrameAncestors;
use HighSolutions\TranslationManager\Http\PageLanguage;
use HighSolutions\TranslationManager\Http\RestoreTranslations;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Sheets\SheetStore;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Session\Middleware\StartSession;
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
        $configPath = __DIR__ . '/../config/translation-tool.php';
        $this->mergeConfigFrom($configPath, 'translation-tool');
        $this->publishes([
            $configPath => config_path('translation-tool.php')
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
        $this->app->singleton("command.translation-tool.{$name}", function($app) use ($class) {
            return new $class($app['translation-tool']);
        });

        $this->commands("command.translation-tool.{$name}");
    }

    private function _managerRegister() 
    {
        $this->app->singleton('translation-tool', function($app) {
            return $app->make(Manager::class);
        });

        $this->app->singleton(Signatures::class, function($app) {
            return new Signatures($app['config']['translation-tool.storage_path']);
        });

        $this->app->singleton(Failures::class, function($app) {
            return new Failures($app['config']['translation-tool.storage_path']);
        });

        $this->app->singleton(WriteLock::class, function($app) {
            return new WriteLock($app['config']['translation-tool.storage_path']);
        });

        $this->app->singleton(LangFiles::class, function($app) {
            $config = $app['config']['translation-tool'];

            return new LangFiles(
                $app->langPath(),
                new LangWriter,
                $app->make(Signatures::class),
                $config['exclude_langs'] ?? [],
                $config['exclude_groups'] ?? [],
                $config['source_locale'] ?: $app['config']['app.locale'],
            );
        });

        $this->app->singleton(SheetStore::class, function($app) {
            return new SheetStore($app['config']['translation-tool.storage_path'] . '/sheets');
        });

        $this->app->singleton(Importer::class);
        $this->app->singleton(Saver::class);
        $this->app->singleton(Deleter::class);

        $this->app->singleton(ContentGroups::class, function($app) {
            $config = $app['config']['translation-tool'];

            return new ContentGroups($config['content_groups'] ?? [], $config['default_content_group'] ?? null);
        });

        $this->app->singleton(Marker::class, function($app) {
            $find = (array) ($app['config']['translation-tool.find'] ?? []);

            return new Marker($app->make(ContentGroups::class), $app->make(LangFiles::class), (array) ($find['skip_content_groups'] ?? []), (array) ($find['skip_except_keys'] ?? []));
        });

        // Not shared: every use reads the grant again, so a removed grant takes effect at once.
        $this->app->bind(Access::class);

        // Machine translation for the AI button; an application or a test may bind its own.
        $this->app->bind(TranslationProvider::class, function($app) {
            $config = $app['config']['translation-tool.ai'];

            $cap = fn ($value) => $value === null || $value === '' ? null : (float) $value;
            $budget = new Budget(
                $app['config']['translation-tool.storage_path'],
                $cap($config['budget']['day'] ?? null),
                $cap($config['budget']['month'] ?? null),
                (array) ($config['prices'] ?? []),
            );

            return new ClaudeProvider((string) $config['key'], (string) $config['model'], (string) ($config['context'] ?? ''), (int) ($config['timeout'] ?? 150), $budget);
        });

        // The application's audio clips, from the class the `audio.source` setting names; a test may bind its own.
        $this->app->bind(AudioSource::class, function($app) {
            return $app->make((string) $app['config']['translation-tool.audio.source']);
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
        $this->loadFind();
	}

    /**
     * Find mode, only where the tool is switched on. It reads the session, so
     * it runs right after the session starts, before the application's own
     * middleware translates anything.
     */
    protected function loadFind()
    {
        if (!$this->app['config']->get('translation-tool.enabled')) {
            return;
        }

        $kernel = $this->app->make(Kernel::class);
        $kernel->appendMiddlewareToGroup('web', FindMode::class);
        $kernel->addToMiddlewarePriorityAfter(StartSession::class, FindMode::class);

        $events = $this->app['events'];
        $events->listen(MessageSending::class, CleanMail::class);
        $events->listen(KeyWritten::class, fn (KeyWritten $event) => FindMode::cached($event));
        $events->listen(JobProcessing::class, fn () => FindMode::pause());
        $events->listen([JobProcessed::class, JobExceptionOccurred::class], fn () => FindMode::resume());
    }

    /**
     * Check the lang files before every request, only where the tool is switched on.
     */
    protected function loadRestore()
    {
        if ($this->app['config']->get('translation-tool.enabled')) {
            $this->app->make(Kernel::class)->pushMiddleware(RestoreTranslations::class);
        }
    }

    protected function loadViews()
    {
        $viewPath = __DIR__.'/../resources/views';
        $this->loadViewsFrom($viewPath, 'translation-tool');
        $this->publishes([
            $viewPath => resource_path('views/vendor/translation-tool'),
        ], 'views');
    }

    protected function loadMigrations()
    {
        // Where the tool is off, its tables are never created.
        if ($this->app['config']->get('translation-tool.enabled')) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }
    }

    protected function loadTranslations()
    {
        $translationPath = __DIR__.'/../resources/lang';
        $this->loadTranslationsFrom($translationPath, 'translation-tool');
        
        $this->publishes([
            $translationPath => resource_path('lang/vendor/translation-tool'),
        ], 'translations');
    }

    public function loadRoutes($router) {        
        // Where the tool is off, its pages don't exist.
        if (!$this->app['config']->get('translation-tool.enabled')) {
            return;
        }

        // Never behind the application's own sign-in: translators aren't its users, and Authorize sends guests to the tool's page.
        $config = $this->routeConfig();
        $config['middleware'] = array_values(array_diff((array) ($config['middleware'] ?? []), ['auth']));
        $config['middleware'][] = FrameAncestors::class;
        // After the application's own middleware, so the person's choice wins over the language it set.
        $config['middleware'][] = PageLanguage::class;

        // Open to everyone: the sign-in page and the files it needs.
        $router->group($config, function($router) {
            $router->get('/login', 'LoginController@show')->name('translation-manager.login');
            $router->post('/login', 'LoginController@login')->middleware('throttle:30,1')->name('translation-manager.login.submit');
            $router->post('/logout', 'LoginController@logout')->name('translation-manager.logout');
            $router->post('/page-language', 'PageLanguageController@store')->name('translation-manager.page-language');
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
            $router->post('/find/mode', 'FindController@mode')->name('translation-manager.find.mode');
            $router->get('/find/ui', 'FindController@ui')->name('translation-manager.find.ui');
            $router->get('/find/texts', 'FindController@texts')->name('translation-manager.find.texts');
            $router->get('/changes', 'PageController@changes')->name('translation-manager.changes');
            $router->post('/languages', 'PageController@languages')->name('translation-manager.languages');
            // A download of every text reads the whole table.
            $router->get('/sheet', 'SheetController@download')->middleware('throttle:20,1')->name('translation-manager.sheet');
            // An upload is only read and kept; it is saved by the confirm, after the person has seen what it changes.
            $router->post('/sheet', 'SheetController@upload')->middleware('throttle:20,1')->name('translation-manager.sheet.upload');
            $router->get('/sheet/{token}', 'SheetController@preview')->where('token', '[a-f0-9]{40}')->name('translation-manager.sheet.preview');
            $router->post('/sheet/{token}', 'SheetController@confirm')->where('token', '[a-f0-9]{40}')->middleware('throttle:20,1')->name('translation-manager.sheet.confirm');
            // The audio page answers only where the application has named its clips (the `audio.source` setting).
            $router->get('/audio', 'AudioController@index')->name('translation-manager.audio');
            $router->post('/audio', 'AudioController@store')->middleware('throttle:60,1')->name('translation-manager.audio.store');
            // Nothing keeps a copy of a deleted file.
            $router->delete('/audio', 'AudioController@destroy')->middleware($admin)->name('translation-manager.audio.destroy');
            // A whole folder's files at once, in every language.
            $router->get('/audio/zip', 'AudioController@zip')->middleware($admin)->name('translation-manager.audio.zip');
            // What changed in the audio since the files were last moved to the other server.
            $router->get('/audio/waiting', 'AudioWaitingController@index')->middleware($admin)->name('translation-manager.audio.waiting');
            $router->post('/audio/waiting', 'AudioWaitingController@moved')->middleware($admin)->name('translation-manager.audio.moved');
            $router->get('/audio/waiting/changed', 'AudioWaitingController@changed')->middleware($admin)->name('translation-manager.audio.waiting.changed');
            $router->get('/audio/waiting/deleted', 'AudioWaitingController@deleted')->middleware($admin)->name('translation-manager.audio.waiting.deleted');
            $router->get('/audio/waiting/zip', 'AudioWaitingController@zip')->middleware($admin)->name('translation-manager.audio.waiting.zip');
            $router->get('/waiting', 'PageController@waiting')->middleware($admin)->name('translation-manager.waiting');
            $router->post('/import', 'Controller@postImport')->middleware($admin)->name('translation-manager.import');
            // A delete takes the key off every page that uses it.
            $router->post('/delete/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'DeletedController@destroy')->middleware($admin)->name('translation-manager.delete');
            $router->get('/deleted', 'DeletedController@index')->middleware($admin)->name('translation-manager.deleted');
            $router->post('/undelete/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'DeletedController@restore')->middleware($admin)->name('translation-manager.undelete');
            $router->post('/purge/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'DeletedController@purge')->middleware($admin)->name('translation-manager.purge');
            // The order of a file's keys is the same for everyone.
            $router->post('/order/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'OrderController@move')->middleware($admin)->name('translation-manager.order');
            $router->delete('/order/{group}/{group2?}/{group3?}/{group4?}/{group5?}', 'OrderController@reset')->middleware($admin)->name('translation-manager.order.reset');
            $router->get('/translators', 'TranslatorController@index')->middleware($admin)->name('translation-manager.translators');
            $router->post('/translators', 'TranslatorController@store')->middleware($admin)->name('translation-manager.translators.store');
            // A plain id, looked up after Authorize: a model binding would answer 404 or 403 to anyone and tell which ids exist.
            $router->put('/translators/{account}', 'TranslatorController@update')->middleware($admin)->whereNumber('account')->name('translation-manager.translators.update');
            $router->delete('/translators/{account}', 'TranslatorController@destroy')->middleware($admin)->whereNumber('account')->name('translation-manager.translators.destroy');
        });
    }

    private function routeConfig() {
        return $this->app['config']->get('translation-tool.route', []);
    }

	/**
	 * Get the services provided by the provider.
	 *
	 * @return array
	 */
	public function provides()
	{
		return [
            'translation-tool',
            'command.translation-tool.reset',
            'command.translation-tool.import',
            'command.translation-tool.clean',
        ];
	}

}
