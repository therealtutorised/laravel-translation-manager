<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * Deleting a key, the list of deleted keys, restoring one and deleting one for good. Admins only.
 */
class DeletedController extends BaseController
{

    /** Deleted keys per page. */
    const PAGE = 100;

    public function __construct(protected Service $service, protected Deleter $deleter)
    {
    }

    public function destroy(Request $request)
    {
        $group = $this->service->existingGroup('delete/');

        try {
            $this->deleter->delete($group, (string) $request->input('key'));
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->text(),
            ];
        }

        return [
            'success' => true,
        ];
    }

    /**
     * The deleted keys with the texts they had, newest first.
     */
    public function index()
    {
        $page = Translation::onlyDeleted()->select('group', 'key')->selectRaw('MAX(changed_at) as deleted_at')
            ->groupBy('group', 'key')->orderByDesc('deleted_at')->orderBy('group')->orderBy('key')
            ->toBase()->simplePaginate(self::PAGE);

        $keys = [];
        foreach ($page->items() as $item) {
            $keys[$item->group . '|' . $item->key] = ['file' => (string) $item->group, 'key' => (string) $item->key, 'rows' => []];
        }

        if ($keys !== []) {
            $rows = Translation::onlyDeleted()->where(function ($query) use ($keys) {
                foreach ($keys as $key) {
                    $query->orWhere(fn ($query) => $query->where('group', $key['file'])->where('key', $key['key']));
                }
            })->orderBy('locale')->get();

            foreach ($rows as $row) {
                $keys[$row->group . '|' . $row->key]['rows'][] = $row;
            }
        }

        return view('translation-tool::deleted', $this->service->page([
            'keys' => array_values($keys),
            'newer' => $page->previousPageUrl(),
            'older' => $page->nextPageUrl(),
        ]));
    }

    public function restore(Request $request)
    {
        $group = $this->service->existingGroup('undelete/');
        $key = (string) $request->input('key');
        $back = redirect()->back(fallback: route('translation-manager.deleted'));

        try {
            $this->deleter->restore($group, $key);
        } catch (LangFileException $e) {
            return $back->withErrors($e->text());
        }

        return $back->with('translation-manager.status', trans('translation-tool::panel.deleted.restored', ['key' => $group . '.' . $key]));
    }

    /**
     * Delete a deleted key for good.
     */
    public function purge(Request $request)
    {
        // Not only existing files: the keys of a file that is gone must be removable too.
        $group = $this->service->getGroup('purge/');
        $key = (string) $request->input('key');
        $back = redirect()->back(fallback: route('translation-manager.deleted'));

        try {
            $this->deleter->purge($group, $key);
        } catch (LangFileException $e) {
            return $back->withErrors($e->text());
        }

        return $back->with('translation-manager.status', trans('translation-tool::panel.deleted.purged', ['key' => $group . '.' . $key]));
    }

}
