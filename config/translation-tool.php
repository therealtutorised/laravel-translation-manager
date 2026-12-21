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
     * Time zone of the dates and times on the tool's pages, for example
     * 'Europe/Helsinki'. Null shows them in the application's time zone
     * (`app.timezone`). Only what the pages show changes: the database keeps
     * the application's time.
     *
     * @type string|null
     */
    'timezone' => env('TRANSLATION_MANAGER_TIMEZONE'),

    /**
     * The language of the tool's own pages. Everyone picks theirs in the top
     * bar or on the sign-in page; the browser keeps the choice.
     *
     * `default`: the language until a person picks one. Null uses the
     * language the application set for the request.
     *
     * `choices`: the languages offered: code => the name shown in the menu.
     * The tool has texts in `en`, `fi` and `sv` (the Swedish texts also
     * under `se`). List the codes the application itself uses: its own
     * texts on these pages (the `browse_view`, its error pages) follow the
     * choice. The tool's forms have their own error messages.
     */
    'page_language' => [
        'default' => 'en',
        'choices' => [
            'en' => 'English',
            'fi' => 'Suomi',
            'sv' => 'Svenska',
        ],
    ],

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
     * A link back to the application in the page's top bar, for admins. Null hides it.
     *
     * @type string|null
     */
    'back_url' => null,

    /**
     * The application's logout URL (a POST with the CSRF token), for admins.
     * Translators log out of the tool itself. Null hides the button.
     *
     * @type string|null
     */
    'logout_url' => null,

    /**
     * The application's sign-in page, linked from the tool's own sign-in page
     * for admins, who sign in to the application. Null hides the link.
     *
     * @type string|null
     */
    'app_login_url' => null,

    /**
     * A view of the application shown to translators in the top bar, for
     * example a form to look at the site as a sample user. Null shows nothing.
     *
     * @type string|null
     */
    'browse_view' => null,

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
        // No "auth": the tool sends people without a session to its own sign-in page.
        'middleware' => [
	        'web',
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

    /**
     * Limits for an uploaded spreadsheet: the file's size in kilobytes, its
     * size once unpacked (an .xlsx file is a zip), and the rows of a sheet.
     * A larger file is refused before it is read.
     *
     * @type array
     */
    'sheet' => [
        'max_kb' => 5120,
        'max_unzipped_kb' => 30720,
        'max_rows' => 20000,
    ],

    /**
     * The audio page: the application's audio clips folder by folder, one
     * column per language, with play, change, download and delete.
     *
     * `source`: a class of the application that implements
     * `HighSolutions\TranslationManager\Audio\AudioSource`. It lists the
     * clips and writes their files; the package knows nothing about where
     * they are. Null switches the audio page off.
     *
     * `max_kb`: the largest file an upload may be, in kilobytes. Only mp3
     * files are taken.
     *
     * `move_hint`: a text for the admin page "Audio waiting to be moved",
     * which lists the files changed in the tool since they were last moved
     * to another server. The tool moves nothing itself; put here how the
     * files are moved, for example the copy command. Shown as it is
     * written, line breaks kept. Null shows no hint.
     *
     * Admins do everything on the page. A translator account needs the
     * "Audio" group, ticked on the translators page; it then changes clips
     * in its own languages. Only admins delete a clip's file. The group is
     * stored with the account's content groups as "@audio", so no content
     * group may have that name.
     *
     * @type array
     */
    'audio' => [
        'source' => null,
        'max_kb' => 10240,
        'move_hint' => null,
    ],

    /*
     * Admins are the application's users that pass a gate it defines:
     *
     *  Gate::define('translation-manager.admin', fn ($user) => ...);
     *
     * Admins can do everything, including creating translator accounts.
     * Translators sign in on the tool's own page (`login` under the route prefix) with
     * those accounts, which live in the tool's tables, not among the
     * application's users. They edit only the languages and content groups
     * their account is granted. Without the gate, only translators get in.
     */

    /*
     * Find mode: a switch for admins and translators. While it is on for a
     * session, every text from the lang files that the application shows them
     * ends in a hidden code that names its key, so a click on a text on a
     * page opens it in the tool beside the page.
     *
     * `skip_content_groups`: texts of these content groups get no code.
     * Use it for texts the application cuts into letters or compares with
     * what a person types; a code in them would change how the page works.
     *
     * `missing_keys`: a text that is missing in the page's language is shown
     * as its key; with this on, that key gets a code too, so the missing
     * text can be opened from the page. Off by default: code that tells a
     * missing text by comparing it with its key (`__($key) === $key`) would
     * take the coded key for a text. Make such code ask `Lang::has()` first.
     *
     * `skip_except`: request paths where the skipped groups get codes after
     * all, with `*` wildcards and no leading slash. List only pages that
     * show those texts and do nothing else with them. It counts for page
     * loads (GET) only, never for a request that sends something.
     *
     * `skip_except_keys`: keys of the skipped groups that get codes after
     * all, on every page: lang file => key patterns with `*` wildcards,
     * like a content group's `keys`. List only texts the application shows
     * and does nothing else with, such as a button or an instruction:
     *
     *  'skip_except_keys' => ['exam' => ['next', 'help_*']],
     *
     * `except`: request paths where find mode stays off, with `*` wildcards
     * and no leading slash. List every path that makes a file (a spreadsheet,
     * a PDF): the file would carry the codes to whoever opens it.
     */
    'find' => [
        'missing_keys' => false,
        'skip_content_groups' => [],
        'skip_except' => [],
        'skip_except_keys' => [],
        'except' => [],
    ],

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
