<?php

namespace HighSolutions\TranslationManager\Http;

use Closure;
use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\LoginController;
use Illuminate\Http\Request;

/**
 * Lets in admins and translators; with "admin", admins only. Nobody signed in
 * gets the tool's sign-in page.
 */
class Authorize
{

    public function handle(Request $request, Closure $next, ?string $level = null)
    {
        LoginController::endStaleSession($request);
        $access = app(Access::class);

        if ($access->guest()) {
            abort_if($request->expectsJson(), 401);

            return redirect()->guest(route('translation-manager.login'));
        }

        abort_unless($level === 'admin' ? $access->isAdmin() : $access->allowed(), 403);

        return $next($request);
    }

}
