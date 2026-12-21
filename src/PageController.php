<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * The pages beside the grid: search, one text, the texts waiting for a
 * commit and the change log; and a person's choice of shown languages.
 */
class PageController extends BaseController
{

    /** Change log lines per page. */
    const PAGE = 100;

    public function __construct(protected Service $service)
    {
    }

    /**
     * A search across all files, by key, text or full key, with the grid's filters.
     */
    public function search(Request $request, Finder $finder)
    {
        $filters = $finder->filters($request);
        $locales = $this->service->gridLocales($filters);
        $found = $finder->filtering($filters) ? $finder->find($locales, $this->service->allLocales(), $filters, null, Finder::LIMIT) : ['rows' => [], 'more' => false];

        return view('translation-tool::search', $this->service->page([
            'locales' => $locales,
            'rows' => $found['rows'],
            'numbers' => app(KeyOrder::class)->numbers(array_keys($found['rows'])),
            'more' => $found['more'],
            'conflicts' => $finder->conflictTexts($found['rows']),
            'filters' => $filters,
            'editors' => $finder->editors(),
            'searched' => $finder->filtering($filters),
        ]));
    }

    /**
     * One key in every language shown, with its history.
     */
    public function text(Request $request, Finder $finder, Access $access)
    {
        $group = $this->service->existingGroup('text/');
        $key = (string) $request->query('key');
        abort_unless($key !== '' && $access->canUseKey($group, $key), 403);

        // The key exists when a language the person may see has it; the shown languages decide the rows.
        $locales = $this->service->locales();
        $cells = Translation::where('group', $group)->where('key', $key)->whereIn('locale', $this->service->allLocales())->get()->keyBy('locale')->all();
        abort_if($cells === [], 404);

        $rows = [$group => [$key => array_intersect_key($cells, array_flip($locales))]];

        // The history narrows to one shown language; any other value lists them all.
        $historyLocale = $request->query('lang');
        $historyLocale = is_string($historyLocale) && in_array($historyLocale, $locales, true) ? $historyLocale : null;

        // The tool's own lines don't change a text, and there is one per deploy: shown only when asked for.
        $all = $request->boolean('all');
        $history = Change::where('group', $group)->where('key', $key)->whereIn('locale', $historyLocale === null ? $locales : [$historyLocale]);

        return view('translation-tool::text', $this->service->page([
            'group' => $group,
            'key' => $key,
            'locales' => $locales,
            'rows' => $rows,
            'conflicts' => $finder->conflictTexts($rows),
            'historyLocale' => $historyLocale,
            'history' => (clone $history)->when(!$all, fn ($query) => $query->whereNotIn('action', Change::BOOKKEEPING))->orderByDesc('id')->limit(200)->get(),
            'toolLines' => $history->whereIn('action', Change::BOOKKEEPING)->count(),
            'all' => $all,
        ]));
    }

    /**
     * Texts written and keys deleted on this server that version control
     * doesn't hold yet, by lang file. Admins only.
     *
     * The files are checked first and each change is then looked up in its
     * file, so the page marks a change that is not written: people copy the
     * files to version control by this list.
     */
    public function waiting(Importer $importer, LangFiles $langFiles)
    {
        $names = Translation::waiting()->toBase()->select('locale', 'group')->distinct()->get()
            ->map(fn ($row) => $row->locale . '/' . $row->group)->all();

        try {
            $importer->check($names);
        } catch (\Throwable $e) {
            // The list is still worth showing; its marks tell what is not written.
            report($e);
        }

        $files = [];
        $unwritten = [];
        $rows = Translation::waiting()->orderBy('locale')->orderBy('group')->orderBy('key')->get();

        foreach ($rows as $row) {
            $files[$row->locale . '/' . $row->group . '.php'][] = $row;
        }

        foreach ($files as $fileRows) {
            try {
                $texts = $langFiles->read($fileRows[0]->locale, $fileRows[0]->group);
            } catch (\Throwable $e) {
                // A file that doesn't load holds none of the changes.
                $texts = null;
            }

            foreach ($fileRows as $row) {
                $inFile = $texts[$row->key] ?? null;
                // A deleted key is written when the file lacks it, a text when the file holds it.
                $wanted = in_array($row->status, Translation::GONE, true) ? null : $row->value;

                if ($texts === null || $inFile !== $wanted) {
                    $unwritten[$row->id] = true;
                }
            }
        }

        return view('translation-tool::waiting', $this->service->page([
            'files' => $files,
            'unwritten' => $unwritten,
            'conflicts' => Translation::where('status', Translation::STATUS_CONFLICT)->count(),
        ]));
    }

    /**
     * The change log of the shown languages, newest first. Translators see only their own content groups.
     */
    public function changes(Request $request, Access $access)
    {
        $data = $request->validate([
            'by' => ['nullable', 'string', 'regex:' . Actor::KEY_PATTERN],
            'file' => ['nullable', 'string', 'max:100'],
            'before' => ['nullable', 'integer', 'min:1'],
        ], Finder::messages());

        $menu = $this->service->menu();
        $files = Service::menuFiles($menu);
        $locales = $this->service->locales();
        // A mark that the audio files were moved is about no language.
        $query = Change::where(fn ($query) => $query->whereIn('locale', $locales)->orWhere('action', Change::ACTION_AUDIO_MOVED));

        if (!$access->isAdmin()) {
            // Audio lines belong to no lang file: they are for people who may open the audio page.
            $audio = Service::audioEnabled() && $access->hasAudio();
            $query->where(fn ($query) => $query->whereIn('group', $files)->when($audio, fn ($query) => $query->orWhere('group', 'like', Change::AUDIO_PREFIX . '%')));
        }

        if (!empty($data['before'])) {
            $query->where('id', '<', $data['before']);
        }

        if (!empty($data['by'])) {
            [$type, $id] = Actor::splitKey($data['by']);
            $query->where('user_type', $type)->where('user_id', $id);
        }

        if (!empty($data['file'])) {
            $query->where('group', $data['file']);
        }

        // The tool's own lines don't change a text, and there is one per deploy and waiting text: listed only when asked for.
        $all = $request->boolean('all');

        if (!$all) {
            $query->whereNotIn('action', Change::BOOKKEEPING);
        }

        // Read newest first until a page is full: a translator's mixed files hold other groups' keys too.
        $changes = $query->lazyByIdDesc(500)
            ->filter(fn ($change) => $change->audioFolder() !== null ? $access->hasAudio() : $access->canUseKey($change->group, $change->key))
            ->take(self::PAGE + 1)
            ->values()
            ->collect();
        $more = $changes->count() > self::PAGE;
        $changes = $changes->take(self::PAGE);

        $editors = Change::query()->select('user_id', 'user_type', 'user_name')->whereNotNull('user_id')->distinct()->toBase()->get()
            ->mapWithKeys(fn ($row) => [Actor::key($row->user_type, (int) $row->user_id) => (string) ($row->user_name ?? '#' . $row->user_id)])->sort()->all();

        return view('translation-tool::changes', $this->service->page([
            'menu' => $menu,
            'files' => $files,
            'changes' => $changes,
            'older' => $more ? route('translation-manager.changes', array_filter(['by' => $data['by'] ?? null, 'file' => $data['file'] ?? null, 'all' => $all, 'before' => $changes->last()->id])) : null,
            'newest' => empty($data['before']) ? null : route('translation-manager.changes', array_filter(['by' => $data['by'] ?? null, 'file' => $data['file'] ?? null, 'all' => $all])),
            'editors' => $editors,
            'by' => $data['by'] ?? null,
            'file' => $data['file'] ?? null,
            'all' => $all,
        ]));
    }

    /**
     * Save the languages the person wants the pages to show, out of those
     * they may see; `all` shows every one of them again.
     */
    public function languages(Request $request, ShownLocales $shown)
    {
        $all = $this->service->allLocales();
        // Anything that is not one of the person's languages is left out, so there is nothing to refuse.
        $picked = $request->boolean('all') ? $all : array_filter((array) $request->input('locales'), 'is_string');

        return redirect()->back(fallback: route('translation-manager.index'))->withCookie($shown->remember($picked, $all));
    }

}
