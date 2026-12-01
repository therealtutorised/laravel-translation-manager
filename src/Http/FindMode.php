<?php

namespace HighSolutions\TranslationManager\Http;

use Closure;
use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\AssetController;
use HighSolutions\TranslationManager\Find\FindTranslator;
use HighSolutions\TranslationManager\Find\Marker;
use HighSolutions\TranslationManager\LoginController;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Find mode: a switch in an admin's or translator's session. While it is on,
 * the application's texts carry their keys' hidden codes and its HTML pages
 * get the tool's page script, so a click on a text can open it in the tool.
 *
 * Only that session's requests are changed, and only for the request: the
 * application's own translator is put back afterwards. The cache is left as
 * it is, but a coded text never stays in it.
 */
class FindMode
{

    const SESSION = 'translation-tool.find';
    const ATTRIBUTE = 'translation-tool.find';
    const TEXTS = 'texts';
    const KEYS = 'keys';
    const MODES = [self::TEXTS, self::KEYS];

    /** @var array{find: FindTranslator, translator: mixed}|null  What the running request swapped. */
    protected static ?array $running = null;

    /** @var int  Jobs running inside the request right now. */
    protected static int $paused = 0;

    /**
     * The mode find mode runs in for this request, or null. Set by the middleware.
     */
    public static function active(?Request $request = null): ?string
    {
        return ($request ?? request())->attributes->get(self::ATTRIBUTE);
    }

    /**
     * The switch in the session, whether or not it applies to this request.
     */
    public static function chosen(Request $request): ?string
    {
        $mode = $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        return in_array($mode, self::MODES, true) ? $mode : null;
    }

    public function handle(Request $request, Closure $next)
    {
        $mode = $this->applies($request);

        // A request handled inside a find-mode request is in find mode already.
        if ($mode === null || self::$running !== null) {
            return $next($request);
        }

        $request->attributes->set(self::ATTRIBUTE, $mode);
        // On the paths the application lists, the skipped content groups get codes after all. Page loads only:
        // a request that sends answers may compare them with those texts.
        app(Marker::class)->skipping(!($request->isMethodSafe() && $request->is(...(array) config('translation-tool.find.skip_except', []))));
        $this->start($mode);

        try {
            $response = $next($request);
        } finally {
            $this->stop();
        }

        if ($this->isFile($response)) {
            // The file may hold codes: this path belongs in the list of paths where find mode stays off.
            Log::warning('A file was made in find mode. Add its path to translation-tool.find.except.', ['path' => $request->path()]);

            return $response;
        }

        return $this->withScript($response, $request);
    }

    /**
     * Never on the tool's own pages, on the paths the application excepts, or
     * for a session that has lost its access to the tool.
     */
    protected function applies(Request $request): ?string
    {
        $mode = self::chosen($request);

        if ($mode === null) {
            return null;
        }

        // A translator whose password changed or whose account is gone loses the session here, not a page later.
        LoginController::endStaleSession($request);

        $prefix = trim((string) config('translation-tool.route.prefix'), '/');
        if ($request->is($prefix, $prefix . '/*', ...(array) config('translation-tool.find.except', []))) {
            return null;
        }

        if (!app(Access::class)->allowed()) {
            $request->session()->forget(self::SESSION);

            return null;
        }

        return $mode;
    }

    protected function start(string $mode): void
    {
        $translator = app('translator');

        self::$running = [
            'find' => FindTranslator::wrap($translator, app(Marker::class), $mode === self::KEYS, (bool) config('translation-tool.find.missing_keys', false)),
            'translator' => $translator,
        ];
        self::$paused = 0;

        self::swap(self::$running['find']);
    }

    protected function stop(): void
    {
        if (self::$running === null) {
            return;
        }

        // The application set the page's language on the find translator; what runs after the response keeps it.
        self::$running['translator']->setLocale(self::$running['find']->getLocale());
        self::swap(self::$running['translator']);
        self::$running = null;
        self::$paused = 0;
        app(Marker::class)->skipping(true);
    }

    protected static function swap($translator): void
    {
        app()->instance('translator', $translator);
        Facade::clearResolvedInstance('translator');
    }

    /**
     * A job that runs inside the request (a sync queue) makes files and mail
     * for other people: it gets the application's own translator.
     */
    public static function pause(): void
    {
        if (self::$running === null || self::$paused++ > 0) {
            return;
        }

        self::$running['translator']->setLocale(self::$running['find']->getLocale());
        self::swap(self::$running['translator']);
    }

    public static function resume(): void
    {
        if (self::$running === null || self::$paused === 0 || --self::$paused > 0) {
            return;
        }

        self::$running['find']->setLocale(self::$running['translator']->getLocale());
        self::swap(self::$running['find']);
    }

    /**
     * A text with a code that a find-mode request puts in the cache is taken
     * out again at once: the cache is shared with everyone else, who must
     * never be served it. The request itself still has the value.
     */
    public static function cached(KeyWritten $event): void
    {
        if (self::$running === null || self::$paused > 0) {
            return;
        }

        try {
            $bytes = is_string($event->value) ? $event->value : serialize($event->value);
        } catch (\Throwable $e) {
            return;
        }

        // The UTF-8 bytes of U+E0100..U+E01EF.
        if (preg_match('/\xF3\xA0[\x84-\x87][\x80-\xBF]/', $bytes) !== 1) {
            return;
        }

        $store = Cache::store($event->storeName);
        ($event->tags ? $store->tags($event->tags) : $store)->forget($event->key);

        Log::warning('A text with a key code was cached in find mode and has been removed from the cache.', ['key' => $event->key]);
    }

    protected function isFile($response): bool
    {
        if (!$response instanceof SymfonyResponse) {
            return false;
        }

        $type = strtolower((string) $response->headers->get('Content-Type'));
        $disposition = strtolower((string) $response->headers->get('Content-Disposition'));

        return str_starts_with($disposition, 'attachment')
            || preg_match('#application/(pdf|zip|msword|vnd\.(openxmlformats|ms-|oasis))|text/csv#', $type) === 1;
    }

    /**
     * The page script goes into whole HTML pages only, not into fragments or JSON.
     */
    protected function withScript($response, Request $request)
    {
        // An error page comes without a Content-Type yet; JSON always has one.
        $type = $response instanceof Response ? $response->headers->get('Content-Type') : 'none';
        if ($type !== null && !str_contains($type, 'text/html')) {
            return $response;
        }

        $content = (string) $response->getContent();
        $at = strripos($content, '</body>');

        if ($at === false) {
            return $response;
        }

        $tag = '<script src="' . e(AssetController::url('js/find.js')) . '"'
            . ' data-tm-base="' . e(route('translation-manager.index', [], false)) . '"'
            . ' data-tm-locale="' . e(app()->getLocale()) . '"></script>';

        return $response->setContent(substr($content, 0, $at) . $tag . substr($content, $at));
    }

}
