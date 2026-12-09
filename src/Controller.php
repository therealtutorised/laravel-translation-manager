<?php 

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Find\KeyCode;
use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Service;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{

    /** @var \HighSolutions\TranslationManager\Service  */
    protected $service;

    public function __construct()
    {
        $this->service = new Service;
    }

    public function getIndex(Finder $finder)
    {
        // Counted in every language the person may see, also those they have chosen not to show.
        $all = $this->service->allLocales();
        $conflicts = $finder->count($all, $all, ['q' => '', 'status' => Translation::STATUS_CONFLICT, 'missing' => false, 'ai' => false, 'by' => null, 'in' => null]);

        return view('translation-tool::index', $this->service->page([
            'conflicts' => $conflicts,
            'waiting' => $this->service->canManage() ? Translation::waiting()->count() : null,
        ]));
    }

    public function getView(Request $request, Finder $finder)
    {
        $group = $this->service->existingGroup('view/');
        $filters = $finder->filters($request);
        $locales = $this->service->gridLocales($filters);
        $rows = $finder->find($locales, $this->service->allLocales(), $filters, $group)['rows'];
        // Rows are moved only where the file shows every key, so a row's neighbours are the real ones.
        $canOrder = $this->service->canManage() && !$finder->filtering($filters);

        $contentGroups = app(ContentGroups::class);
        $inFile = array_intersect_key($contentGroups->labels(), array_flip($contentGroups->inFile($group)));
        if ($this->service->canManage() && $contentGroups->ofFile($group) === null) {
            $inFile[Finder::NO_GROUP] = trans('translation-tool::panel.menu.other');
        }

        return view('translation-tool::show', $this->service->page([
            'group' => $group,
            'locales' => $locales,
            'rows' => $rows,
            'conflicts' => $finder->conflictTexts($rows),
            'filters' => $filters,
            'editors' => $finder->editors($group),
            'inFile' => count($inFile) > 1 ? $inFile : [],
            'canOrder' => $canOrder,
            'ordered' => $canOrder && app(KeyOrder::class)->ordered($group),
            'numbers' => app(KeyOrder::class)->numbers([$group]),
        ]));
    }

    public function postAdd(Request $request)
    {
        $group = $this->service->existingGroup('add/');

        try {
            $this->service->add($group, (string) $request->input('keys'));
        } catch (LangFileException $e) {
            return redirect()->back()->withErrors($e->text());
        }

        return redirect()->back();
    }

    public function postEdit(Request $request)
    {
        $group = $this->service->existingGroup('edit/');

        if(in_array($group, $this->service->getConfig('exclude_groups')))
            return [
                'success' => false,
                'msg' => trans('translation-tool::panel.errors.excluded'),
            ];

        try {
            $status = $this->service->edit($group, (string) $request->input('name'), $request->input('value'));
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->text(),
            ];
        }

        return [
            'success' => true,
            'status' => $status,
            'changed' => $this->service->changedLine(Actor::current()->name, now()),
            'find' => $this->saved($group, (string) $request->input('name'), (string) $request->input('value')),
        ];
    }

    /**
     * What an application page behind the side panel needs to show a saved text.
     */
    protected function saved(string $group, string $name, string $value): array
    {
        [$locale, $key] = array_pad(explode('|', $name, 2), 2, '');

        return [
            'key' => $group . '.' . $key,
            'locale' => $locale,
            'value' => KeyCode::strip($value),
            'code' => KeyCode::of($group . '.' . $key),
        ];
    }

    public function postResolve(Request $request)
    {
        $group = $this->service->existingGroup('resolve/');

        try {
            $status = $this->service->resolve($group, (string) $request->input('name'), $request->input('keep'), $request->input('value'));
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->text(),
            ];
        }

        return [
            'success' => true,
            'status' => $status,
        ];
    }

    public function postImport(Request $request)
    {
        $count = $this->service->import();
        $failed = app(Importer::class)->failed();

        if ($request->expectsJson()) {
            return [
                'success' => true,
                'failed' => $failed,
            ];
        }

        $back = redirect()->back()->with('translation-manager.status', trans('translation-tool::panel.import.done', ['count' => $count]));

        // A file left out must not pass for a clean check.
        return $failed === [] ? $back : $back->withErrors(trans('translation-tool::panel.import.failed', ['files' => implode(', ', $failed)]));
    }

}
