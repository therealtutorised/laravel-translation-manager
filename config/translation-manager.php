<?php

return array(

    /**
     * Switch the tool on. Off by default: the tables are not migrated and
     * lang files are not checked or written. Switch it on only on the server
     * where texts are edited.
     *
     * @type boolean
     */
    'enabled' => env('TRANSLATION_MANAGER_ENABLED', false),

    /**
     * Database connection for the tool's tables. Null uses the default connection.
     *
     * @type string|null
     */
    'connection' => env('TRANSLATION_MANAGER_CONNECTION'),

    /**
     * Name of this application, stored on every row. Several applications can
     * share the tables; each one sees only its own rows.
     *
     * @type string
     */
    'app' => env('TRANSLATION_MANAGER_APP', 'app'),

    /**
     * The language the texts are written in first. A key that is new in
     * another language is placed in the same spot as in this language's file.
     * Null uses the application's locale.
     *
     * @type string|null
     */
    'source_locale' => env('TRANSLATION_MANAGER_SOURCE_LOCALE'),

    /**
     * Folder for the tool's own files (the write lock and the list of lang
     * file signatures). It must survive deploys.
     *
     * @type string
     */
    'storage_path' => storage_path('app/translation-manager'),

    /**
     * Attribute of the signed-in user that the change log stores as the name.
     *
     * @type string
     */
    'user_name_attribute' => 'name',

    /**
     * Content groups: named sets of texts, usually by the part of the site
     * that shows them. They tell people where a text appears, and translators
     * are granted access by them.
     *
     * A key belongs to the first group that lists it under its file in
     * `keys`, else to the first group whose `files` match its file, else to
     * `default_content_group`. Both lists take `*` wildcards.
     *
     *  'content_groups' => [
     *      'teacher' => [
     *          'label' => 'Teacher',
     *          'files' => ['teacher', 'teacher_*'],
     *          'keys' => ['messages' => ['save', 'menu.*']],
     *      ],
     *  ],
     *
     * @type array
     */
    'content_groups' => [],

    /**
     * The group of every key that no content group claims. Null leaves those
     * keys to admins only.
     *
     * @type string|null
     */
    'default_content_group' => null,

    /**
     * Readable names for lang files in the page's menu, by file name. Files
     * without one show their file name.
     *
     *  'file_labels' => ['teacher_results' => 'Teacher: results'],
     *
     * @type array
     */
    'file_labels' => [],

    /**
     * A link back to the application in the page's top bar. Null hides it.
     *
     * @type string|null
     */
    'back_url' => null,

    /**
     * The application's logout URL (a POST with the CSRF token). Null hides the button.
     *
     * @type string|null
     */
    'logout_url' => null,

    /*
    |--------------------------------------------------------------------------
    | Routes group config
    |--------------------------------------------------------------------------
    |
    | The default group settings for the elFinder routes.
    |
    */
    'route' => [
        'prefix' => 'translations',
        'namespace' => 'HighSolutions\TranslationManager',
        'middleware' => [
	        'web',
	        'auth',
		],
    ],

	/**
	 * Exclude specific groups from Laravel Translation Manager. 
	 * This is useful if, for example, you want to avoid editing the official Laravel language files.
	 *
	 * @type array
	 *
	 * 	array(
	 *		'pagination',
	 *		'reminders',
	 *		'validation',
	 *	)
	 */
	'exclude_groups' => array(),

    /**
     * Exclude specific langs from Laravel Translation Manager.
     * This is useful if, for example, you want to avoid editing spare lang files or vendor catalog.
     *
     * @type array
     *
     *  array(
     *      'en',
     *      'vendor',
     *  )
     */
    'exclude_langs' => array(
        'vendor',
        // ...
    ),

    /*
     * Who gets in is decided by two gates the application defines:
     *
     *  Gate::define('translation-manager.admin', fn ($user) => ...);
     *  Gate::define('translation-manager.translator', fn ($user) => ...);
     *
     * Admins can do everything. Translators also need a grant, and edit only
     * the languages and content groups it lists. Without the gates nobody gets in.
     */

    /*
     * The AI button fills missing texts with machine translations. Without a
     * key there is no button. `context` is a few lines about the application
     * and its readers for the prompt. `language_names` gives each locale code
     * a name for the prompt, so a code like "se" is never read as another
     * language. `context_locale` is shown to the model beside the source
     * text when it has a text for the key. `batch` is the most texts one
     * request sends; the page repeats requests until none are left.
     *
     * `budget` caps the spending in US dollars per day and per calendar month
     * (null for no cap); when one is used up, the button refuses until the
     * next day or month. `prices` are the model's dollars per million tokens,
     * used to work out what each answer cost.
     */
    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('TRANSLATION_MANAGER_AI_MODEL', 'claude-opus-5-5'),
        'timeout' => 150,
        'batch' => 40,
        'context' => '',
        'context_locale' => 'en',
        'budget' => [
            'day' => env('TRANSLATION_MANAGER_AI_BUDGET_DAY', 5),
            'month' => env('TRANSLATION_MANAGER_AI_BUDGET_MONTH', 20),
        ],
        'prices' => [
            'input' => 4,
            'output' => 20,
            'cache_write' => 5,
            'cache_read' => 0.2,
        ],
        'language_names' => [
            'ar' => 'Arabic',
            'de' => 'German',
            'en' => 'English',
            'es' => 'Spanish',
            'fi' => 'Finnish',
            'fr' => 'French',
            'sk' => 'Slovak',
            'so' => 'Somali',
            'sv' => 'Swedish',
            'ur' => 'Urdu',
        ],
    ],

);
