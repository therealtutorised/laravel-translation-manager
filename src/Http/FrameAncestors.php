<?php

namespace HighSolutions\TranslationManager\Http;

use Closure;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tool's pages may be shown in a frame only by the application's own
 * pages, which do so for the side panel in find mode.
 */
class FrameAncestors
{

    public function handle($request, Closure $next)
    {
        $response = $next($request);

        if ($response instanceof Response) {
            $policy = (string) $response->headers->get('Content-Security-Policy');

            if (!str_contains($policy, 'frame-ancestors')) {
                $response->headers->set('Content-Security-Policy', ltrim(rtrim($policy, '; ') . "; frame-ancestors 'self'", '; '));
            }
        }

        return $response;
    }

}
