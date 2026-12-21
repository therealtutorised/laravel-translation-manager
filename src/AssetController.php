<?php

namespace HighSolutions\TranslationManager;

use Illuminate\Routing\Controller as BaseController;

/**
 * Serves the page's scripts, styles and fonts from the package, so no CDN is
 * needed and an update needs no `vendor:publish`. Only the listed files exist.
 */
class AssetController extends BaseController
{

    const FILES = [
        'css/bootstrap-3.4.1.min.css' => 'text/css',
        'css/bootstrap-editable-1.5.1.css' => 'text/css',
        'css/manager.css' => 'text/css',
        'fonts/glyphicons-halflings-regular.eot' => 'application/vnd.ms-fontobject',
        'fonts/glyphicons-halflings-regular.svg' => 'image/svg+xml',
        'fonts/glyphicons-halflings-regular.ttf' => 'font/ttf',
        'fonts/glyphicons-halflings-regular.woff' => 'font/woff',
        'fonts/glyphicons-halflings-regular.woff2' => 'font/woff2',
        'img/clear.png' => 'image/png',
        'img/loading.gif' => 'image/gif',
        'js/bootstrap-3.4.1.min.js' => 'application/javascript',
        'js/bootstrap-editable-1.5.1.min.js' => 'application/javascript',
        'js/jquery-3.7.1.min.js' => 'application/javascript',
        'js/jquery.tablesorter-2.31.3.min.js' => 'application/javascript',
        'js/sortable-1.15.7.min.js' => 'application/javascript',
        'js/audio.js' => 'application/javascript',
        'js/find.js' => 'application/javascript',
        'js/manager.js' => 'application/javascript',
    ];

    public function show(string $path)
    {
        abort_unless(isset(self::FILES[$path]), 404);

        return response()->file(self::path($path), [
            'Content-Type' => self::FILES[$path],
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function path(string $path): string
    {
        return __DIR__ . '/../resources/assets/' . $path;
    }

    /**
     * The URL of a listed file; the package's own files carry their date, so an update reaches browsers.
     */
    public static function url(string $path): string
    {
        return route('translation-manager.asset', ['path' => $path, 'v' => filemtime(self::path($path))]);
    }

}
