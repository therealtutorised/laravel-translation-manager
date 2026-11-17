<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Validation\Rule;

/**
 * Admins give translators their languages and content groups.
 */
class GrantController extends BaseController
{

    public function index(Request $request, Service $service, LangFiles $files, ContentGroups $contentGroups)
    {
        $grants = Grant::orderBy('user_id')->get();

        if ($request->expectsJson()) {
            return ['grants' => $grants];
        }

        // The users table belongs to the application; the change log knows the names.
        $names = Change::whereIn('user_id', $grants->pluck('user_id'))->whereNotNull('user_name')->orderBy('id')
            ->pluck('user_name', 'user_id')->all();

        return view('translation-manager::grants', $service->page([
            'grants' => $grants,
            'names' => $names,
            'locales' => array_values(array_filter($service->loadLocales(), fn ($locale) => $files->localeExists($locale))),
            'labels' => $contentGroups->labels(),
        ]));
    }

    public function store(Request $request, LangFiles $files, ContentGroups $contentGroups)
    {
        $locale = fn ($attribute, $value, $fail) => is_string($value) && $files->localeExists($value) ? null : $fail('Unknown language.');

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'locales' => ['required', 'array', 'min:1'],
            'locales.*' => ['distinct', $locale],
            'content_groups' => ['required', 'array', 'min:1'],
            'content_groups.*' => ['distinct', Rule::in(array_keys($contentGroups->labels()))],
            'reference_locale' => ['nullable', $locale],
        ]);

        $grant = Grant::updateOrCreate(['user_id' => $data['user_id']], [
            'locales' => array_values($data['locales']),
            'content_groups' => array_values($data['content_groups']),
            'reference_locale' => $data['reference_locale'] ?? null,
        ]);

        if ($request->expectsJson()) {
            return ['success' => true, 'grant' => $grant];
        }

        return redirect()->route('translation-manager.grants')->with('translation-manager.status', trans('translation-manager::panel.grants.saved', ['user' => $grant->user_id]));
    }

    public function destroy(Request $request, int $user)
    {
        Grant::where('user_id', $user)->delete();

        if ($request->expectsJson()) {
            return ['success' => true];
        }

        return redirect()->route('translation-manager.grants')->with('translation-manager.status', trans('translation-manager::panel.grants.removed', ['user' => $user]));
    }

}
