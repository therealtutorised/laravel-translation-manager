<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Sheets\SheetExporter;
use HighSolutions\TranslationManager\Sheets\SheetPlan;
use HighSolutions\TranslationManager\Sheets\SheetReader;
use HighSolutions\TranslationManager\Sheets\SheetStore;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller as BaseController;

/**
 * Translations as a spreadsheet, for people who work in Excel or Google
 * Sheets: a download, and an upload in three steps (read, check, save).
 */
class SheetController extends BaseController
{

    /** Left-out cells the preview lists; the rest are only counted. */
    const LEFT_SHOWN = 200;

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

        return response()->streamDownload(fn () => $exporter->write($book), $exporter->fileName($file, $finder->filtering($filters)), ['Content-Type' => SheetExporter::MIME]);
    }

    /**
     * Read an uploaded spreadsheet and keep what it holds for the preview.
     * Nothing is saved here.
     */
    public function upload(Request $request, SheetReader $reader, SheetStore $store)
    {
        $back = redirect()->back(fallback: route('translation-manager.index'));
        $file = $request->file('sheet');

        if (!$file instanceof UploadedFile) {
            return $back->withErrors(trans('translation-tool::panel.sheet.errors.missing'));
        }

        // PHP's own upload limit can refuse a file before the tool's limit sees it.
        $large = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($file->isValid() && $file->getSize() > (int) config('translation-tool.sheet.max_kb', 5120) * 1024);

        if ($large || !$file->isValid()) {
            return $back->withErrors(trans('translation-tool::panel.sheet.errors.' . ($large ? 'large' : 'unreadable')));
        }

        try {
            $token = $store->put($reader->read($file->getRealPath()));
        } catch (LangFileException $e) {
            return $back->withErrors($e->text());
        }

        return redirect()->route('translation-manager.sheet.preview', ['token' => $token]);
    }

    /**
     * What a kept upload would change, worked out from the tool's texts as they are now.
     */
    public function preview(string $token, SheetStore $store, SheetPlan $plan)
    {
        $upload = $store->get($token);
        if ($upload === null) {
            return $this->gone();
        }

        return view('translation-tool::sheet_preview', $this->service->page(['token' => $token] + $this->sorted($plan->make($upload))));
    }

    /**
     * Save a kept upload. The cells are sorted again first, so the list the
     * person saw is only what they chose from, never what is trusted.
     */
    public function confirm(Request $request, string $token, SheetStore $store, SheetPlan $plan)
    {
        $upload = $store->get($token);
        if ($upload === null) {
            return $this->gone();
        }

        // What the preview listed. Nothing else is saved: a cell that has become a change since then waits for a new look.
        $seen = is_string($request->input('seen')) ? array_values(array_filter(explode(',', $request->input('seen')), 'strlen')) : [];

        try {
            $result = $plan->apply($upload, $this->choices($request, $seen), $seen);
        } catch (LangFileException $e) {
            return redirect()->route('translation-manager.sheet.preview', ['token' => $token])->withErrors($e->text());
        }

        // What could not be written, or was not listed, stays kept: the person can look again without the file.
        $retry = $result['failed'] !== [] || $result['unseen'] > 0;
        if (!$retry) {
            $store->forget($token);
        }

        return view('translation-tool::sheet_result', $this->service->page(['result' => $result, 'retry' => $retry ? $token : null] + $this->sorted($result['plan'])));
    }

    /**
     * The choices for the texts both sides changed: entry id => "mine" or "tool".
     *
     * @param  string[]  $seen  Ids of the entries the preview listed.
     * @return array<string, string>
     */
    protected function choices(Request $request, array $seen): array
    {
        $allowed = [SheetPlan::MINE, SheetPlan::TOOL];

        // One choice for every row without its own, but only for rows the preview listed: a text that changed since then is a new row.
        $rest = $request->input('rest');
        $choices = in_array($rest, $allowed, true) ? array_fill_keys($seen, $rest) : [];

        foreach ((array) $request->input('choices') as $id => $choice) {
            if (in_array($choice, $allowed, true)) {
                $choices[(string) $id] = $choice;
            }
        }

        return $choices;
    }

    /**
     * A plan's entries by case, for the pages.
     */
    protected function sorted(array $plan): array
    {
        $cases = collect($plan['entries'])->groupBy('case');
        $left = $cases->get(SheetPlan::LEFT, collect());

        return [
            'changes' => $cases->get(SheetPlan::CHANGE, collect())->all(),
            'both' => $cases->get(SheetPlan::BOTH, collect())->all(),
            'conflicts' => $cases->get(SheetPlan::CONFLICT, collect())->all(),
            'refused' => $cases->get(SheetPlan::REFUSED, collect())->all(),
            'left' => $left->take(self::LEFT_SHOWN)->all(),
            'leftCounts' => $left->countBy('reason')->all(),
            'ignored' => $plan['ignored'],
            'columns' => $plan['columns'],
        ];
    }

    protected function gone()
    {
        return redirect()->route('translation-manager.index')->withErrors(trans('translation-tool::panel.sheet.errors.gone'));
    }

}
