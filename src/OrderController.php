<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFileException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * The order of a file's keys: moving one key, and going back to the default order. Admins only.
 */
class OrderController extends BaseController
{

    public function __construct(protected Service $service, protected KeyOrder $order)
    {
    }

    /**
     * Move `key` right after the key `after`, or first when there is none.
     */
    public function move(Request $request)
    {
        $group = $this->service->existingGroup('order/');
        $key = $request->input('key');
        $after = $request->input('after');
        // Anything but a key name, such as a list, is a request the page never sends.
        abort_unless(is_string($key) && ($after === null || is_string($after)), 422);

        try {
            $moved = $this->order->move($group, $key, $after === '' ? null : $after);
        } catch (LangFileException $e) {
            return [
                'success' => false,
                'msg' => $e->text(),
            ];
        }

        // The page showed a key that is gone by now.
        return $moved ? ['success' => true] : [
            'success' => false,
            'msg' => trans('translation-tool::panel.order.stale'),
        ];
    }

    public function reset()
    {
        $group = $this->service->existingGroup('order/');
        $back = redirect()->back(fallback: route('translation-manager.view', ['group' => $group]));

        try {
            $this->order->reset($group);
        } catch (LangFileException $e) {
            return $back->withErrors($e->text());
        }

        return $back->with('translation-manager.status', trans('translation-tool::panel.order.resetDone'));
    }

}
