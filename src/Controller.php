<?php 

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFileException;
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

    public function getIndex()
    {
         return view('translation-manager::index', [
            'locales' => $this->service->loadLocales(),
            'groups' => $this->service->getGroups(),
            'highlighted' => $this->service->getHighlighted(),
            'canManage' => $this->service->canManage(),
            'group' => null,
        ]);
    }

    public function getView($group = null)
    {
        $group = $this->service->existingGroup('translations/view/');        

        return view('translation-manager::show', [
            'translations' => $this->service->getTranslations($group),
            'locales' => $this->service->loadLocales(),
            'groups' => $this->service->getGroups(),
            'highlighted' => $this->service->getHighlighted(),
            'canManage' => $this->service->canManage(),
            'group' => $group,
            'deleteEnabled' => $this->service->getConfig('delete_enabled'),
        ]);
    }

    public function postAdd(Request $request)
    {
        $group = $this->service->existingGroup('translations/add/');

        try {
            $this->service->add($group, (string) $request->input('keys'));
        } catch (LangFileException $e) {
            return redirect()->back()->withErrors($e->getMessage());
        }

        return redirect()->back();
    }

    public function postEdit(Request $request)
    {
        $group = $this->service->existingGroup('translations/edit/');

        if(in_array($group, $this->service->getConfig('exclude_groups')))
            return [
                'success' => false,
                'msg' => 'File is excluded',
            ];

        try {
            $status = $this->service->edit($group, (string) $request->input('name'), $request->input('value'));
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->getMessage(),
            ];
        }

        return [
            'success' => true,
            'status' => $status,
        ];
    }

    public function postResolve(Request $request)
    {
        $group = $this->service->existingGroup('translations/resolve/');

        try {
            $status = $this->service->resolve($group, (string) $request->input('name'), $request->input('keep'), $request->input('value'));
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->getMessage(),
            ];
        }

        return [
            'success' => true,
            'status' => $status,
        ];
    }

    public function postDelete()
    {
        list($key, $group) = $this->service->getDeleteParams(func_get_args());
        abort_unless(app(Files\LangFiles::class)->groupExists($group), 404);

        if(in_array($group, $this->service->getConfig('exclude_groups')) || 
            !$this->service->getConfig('delete_enabled')) 
            return [
                'success' => false,
                'msg' => 'Removing key from this file is forbidden.',
            ];

        $this->service->remove($group, $key);

        return [
            'success' => true,
        ];
    }

    public function postImport(Request $request)
    {
        $this->service->import();

        return [
            'success' => true,
        ];
    }

}
