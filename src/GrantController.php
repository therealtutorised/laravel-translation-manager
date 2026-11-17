<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Validation\Rule;

/**
 * Admins give translators their languages and content groups.
 */
class GrantController extends BaseController
{

    public function index()
    {
        return ['grants' => Grant::orderBy('user_id')->get()];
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

        return ['success' => true, 'grant' => $grant];
    }

    public function destroy(int $user)
    {
        Grant::where('user_id', $user)->delete();

        return ['success' => true];
    }

}
