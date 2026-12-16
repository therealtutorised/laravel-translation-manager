<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Ai\AiException;
use HighSolutions\TranslationManager\Ai\AiFiller;
use HighSolutions\TranslationManager\Files\LangFileException;
use Illuminate\Http\Request;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The AI button: fill missing texts with machine translations, and confirm them.
 */
class AiController extends BaseController
{

    public function __construct(protected Service $service)
    {
    }

    /**
     * Fill one batch of missing texts of a file. The page repeats the request
     * while `left` is above zero, sending back the texts that failed as `skip`.
     */
    public function fill(Request $request, AiFiller $filler)
    {
        abort_unless(Service::aiEnabled(), 404);

        $group = $this->service->existingGroup('ai/');
        $data = $request->validate([
            'locales' => ['required', 'array', 'max:50'],
            'locales.*' => ['string', 'max:20'],
            'keys' => ['nullable', 'array', 'max:5000'],
            'keys.*' => ['string', 'max:255'],
            'skip' => ['nullable', 'array', 'max:5000'],
            'skip.*' => ['string', 'max:300'],
        ], $this->messages());

        // A batch waits for the model, and the provider may try twice.
        $timeout = (int) config('translation-tool.ai.timeout');
        @set_time_limit(2 * $timeout + 40);

        // One run at a time per person: parallel runs would pay for the same texts twice.
        $actor = Actor::current();
        $store = Cache::getStore();
        $lock = $store instanceof LockProvider ? $store->lock('translation-manager:ai:' . $actor->id, 2 * $timeout + 60) : null;
        if ($lock !== null && !$lock->get()) {
            return response()->json(['success' => false, 'msg' => trans('translation-tool::panel.ai.errors.running')]);
        }

        try {
            $result = $filler->fill(
                $group,
                $data['locales'],
                $data['keys'] ?? [],
                array_fill_keys($data['skip'] ?? [], true),
                max(1, (int) config('translation-tool.ai.batch')),
            );
        } catch (AiException|LangFileException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()]);
        } finally {
            $lock?->release();
        }

        Log::info('Translation manager: AI fill', ['user' => $actor->id, 'file' => $group, 'filled' => $result['filled']]);

        return ['success' => true] + $result;
    }

    /**
     * Clear the AI mark of one text, a column or a row: `names` holds "locale|key".
     */
    public function confirm(Request $request)
    {
        $group = $this->service->existingGroup('confirm/');
        $data = $request->validate([
            'names' => ['required', 'array', 'max:5000'],
            'names.*' => ['string', 'max:300'],
        ], $this->messages());

        $access = app(Access::class);
        $texts = [];
        foreach ($data['names'] as $name) {
            $parts = explode('|', $name, 2);
            abort_unless(count($parts) === 2 && $access->canEdit($parts[0], $group, $parts[1]), 403);
            $texts[] = $parts;
        }

        return ['success' => true, 'confirmed' => app(Saver::class)->confirm($group, $texts)];
    }

    /**
     * One text of the tool's own for a request the page's script can't
     * send, so no answer depends on the application's validation lang file.
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return array_fill_keys(['required', 'array', 'string', 'max'], trans('translation-tool::panel.grid.error'));
    }

}
