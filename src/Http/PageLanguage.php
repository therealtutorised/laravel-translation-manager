<?php

namespace HighSolutions\TranslationManager\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The language of the tool's own pages: the one the person picked in the
 * top bar or on the sign-in page, or else the configured default.
 *
 * Only the translator's language is set, on the tool's routes and for the
 * request alone. The application's locale stays as the application set it:
 * the tool reads it as the application's own language, not as the language
 * of these pages.
 *
 * The choice is kept in a cookie for the browser, not per person: it gives
 * no rights, and the sign-in page needs it before anyone is known.
 */
class PageLanguage
{

    const COOKIE = 'translation_tool_page_language';

    /** How long the browser keeps the choice: a year, in minutes. */
    const MINUTES = 525600;

    public function handle(Request $request, Closure $next)
    {
        $code = self::current($request);

        if ($code === null) {
            return $next($request);
        }

        $translator = app('translator');
        $before = $translator->getLocale();
        $translator->setLocale($code);

        try {
            return $next($request);
        } finally {
            // What runs after the response, and the next request of a long-lived worker, get the application's language back.
            $translator->setLocale($before);
        }
    }

    /**
     * The languages a person can pick.
     *
     * @return array<string, string>  Language code => the name shown in the menu
     */
    public static function choices(): array
    {
        return array_filter((array) config('translation-tool.page_language.choices', []), 'is_string');
    }

    /**
     * The language the pages are shown in: the person's choice, else the
     * default. Null leaves the language the application set.
     */
    public static function current(?Request $request = null): ?string
    {
        // The cookie comes from the browser: only a code that is offered is used.
        $picked = ($request ?? request())->cookie(self::COOKIE);

        if (is_string($picked) && self::offers($picked)) {
            return $picked;
        }

        $default = config('translation-tool.page_language.default');

        return is_string($default) && $default !== '' ? $default : null;
    }

    public static function offers(string $code): bool
    {
        return array_key_exists($code, self::choices());
    }

    /**
     * The cookie that keeps the person's choice.
     */
    public static function remember(string $code): Cookie
    {
        return cookie(self::COOKIE, $code, self::MINUTES);
    }

}
