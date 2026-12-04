<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Sheets\SheetExporter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * Translations as a spreadsheet, for people who work in Excel or Google Sheets.
 */
class SheetController extends BaseController
{

    public function __construct(protected Service $service)
    {
    }

    /**
     * Download what a grid page shows with the same filters: one file, a
     * search across all files, or every text when nothing narrows it down.
     * The rows come from the grid's own finder, so a person gets only the
     * keys and languages they may see.
     */
    public function download(Request $request, Finder $finder, SheetExporter $exporter, LangFiles $files)
    {
        $file = $request->query('file');
        abort_unless($file === null || (is_string($file) && $files->groupExists($file)), 404);

        $filters = $finder->filters($request);
        $locales = $this->service->gridLocales($filters);
        $rows = $finder->texts($locales, $this->service->allLocales(), $filters, $file);

        if ($rows === []) {
            return redirect()->back(fallback: route('translation-manager.index'))->withErrors(trans('translation-tool::panel.sheet.none'));
        }

        // No file is made that an upload would refuse to read.
        $max = (int) config('translation-tool.sheet.max_rows', 20000);
        if (array_sum(array_map('count', $rows)) > $max) {
            return redirect()->back(fallback: route('translation-manager.index'))->withErrors(trans('translation-tool::panel.sheet.many', ['max' => $max]));
        }

        // Built before the answer starts, so a failure is an error page and not half a file.
        $book = $exporter->build($rows, $locales);

        return response()->streamDownload(fn () => $exporter->write($book), $exporter->fileName(), ['Content-Type' => SheetExporter::MIME]);
    }

}
