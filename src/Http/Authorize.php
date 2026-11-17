<?php

namespace HighSolutions\TranslationManager\Http;

use Closure;
use HighSolutions\TranslationManager\Access;
use Illuminate\Http\Request;

/**
 * Lets in admins and translators with a grant; with "admin", admins only.
 */
class Authorize
{

    public function handle(Request $request, Closure $next, ?string $level = null)
    {
        $access = app(Access::class);

        abort_unless($level === 'admin' ? $access->isAdmin() : $access->allowed(), 403);

        return $next($request);
    }

}
