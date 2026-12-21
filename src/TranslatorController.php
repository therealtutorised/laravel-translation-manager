<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admins create translator accounts and give each one its languages and
 * content groups. An account and its grant are saved together.
 */
class TranslatorController extends BaseController
{

    /** The translators page: every account with its grant. Admins only. */
    public function index(Request $request, Service $service, LangFiles $files, ContentGroups $contentGroups)
    {
        $accounts = Account::with('grant')->orderBy('name')->get();

        if ($request->expectsJson()) {
            return ['translators' => $accounts];
        }

        return view('translation-tool::translators', $service->page([
            'accounts' => $accounts,
            'locales' => $this->locales($service, $files),
            'labels' => $contentGroups->labels(),
            'audio' => Service::audioEnabled(),
        ]));
    }

    /** Creates an account with its grant. Admins only. */
    public function store(Request $request, Service $service, LangFiles $files, ContentGroups $contentGroups)
    {
        $data = $this->validated($request, $service, $files, $contentGroups, null);

        $account = $this->connection()->transaction(function () use ($data) {
            $account = Account::create(['name' => $data['name'], 'username' => $data['username'], 'password' => $data['password']]);
            $this->saveGrant($account, $data);

            return $account;
        });

        return $this->done($request, $account, 'saved');
    }

    /** Saves an account's name, username, grant and, when given, a new password. Admins only. */
    public function update(Request $request, int $account, Service $service, LangFiles $files, ContentGroups $contentGroups)
    {
        $account = Account::findOrFail($account);
        $data = $this->validated($request, $service, $files, $contentGroups, $account);

        $this->connection()->transaction(function () use ($account, $data) {
            $account->fill(['name' => $data['name'], 'username' => $data['username']]);
            if (!empty($data['password'])) {
                $account->password = $data['password'];
                // Other devices signed in with "remember me" lose the old password's session.
                $account->setRememberToken(null);
            }
            $account->save();
            $this->saveGrant($account, $data);
        });

        return $this->done($request, $account, 'saved');
    }

    /** Removes an account and its grant; its changes stay in the log. Admins only. */
    public function destroy(Request $request, int $account)
    {
        $account = Account::findOrFail($account);

        $this->connection()->transaction(function () use ($account) {
            Grant::where('account_id', $account->id)->delete();
            $account->delete();
        });

        return $this->done($request, $account, 'removed');
    }

    /**
     * @return array{name: string, username: string, password: string|null, locales: string[], content_groups: string[], reference_locale: string|null}
     */
    protected function validated(Request $request, Service $service, LangFiles $files, ContentGroups $contentGroups, ?Account $account): array
    {
        $locale = Rule::in($this->locales($service, $files));
        // The Audio group is a tick box of its own, only where the audio page is on.
        $groups = array_merge(array_map('strval', array_keys($contentGroups->labels())), Service::audioEnabled() ? [Access::AUDIO_GROUP] : []);

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._@-]+$/', Rule::unique(Account::class, 'username')->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'min:12', 'max:200'],
            'locales' => ['nullable', 'array'],
            'locales.*' => ['distinct', $locale],
            'content_groups' => ['nullable', 'array'],
            'content_groups.*' => ['distinct', Rule::in($groups)],
            'reference_locale' => ['nullable', $locale],
            'row' => ['nullable', 'string', 'max:20'],
        ], $this->messages()) + ['password' => null, 'locales' => [], 'content_groups' => [], 'reference_locale' => null];
    }

    /**
     * The form's own error texts, so they don't depend on the application's validation lang file.
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $text = fn (string $key) => trans('translation-tool::panel.translators.errors.' . $key);

        return [
            'name.required' => $text('name'),
            'name.max' => $text('nameLong'),
            'username.required' => $text('username'),
            'username.max' => $text('usernameLong'),
            'username.regex' => $text('usernameChars'),
            'username.unique' => $text('usernameTaken'),
            'password.required' => $text('password'),
            'password.min' => $text('passwordShort'),
            'password.max' => $text('passwordLong'),
            // The page's own form can't fail the rest.
            'string' => $text('invalid'),
            'array' => $text('invalid'),
            'in' => $text('invalid'),
            'distinct' => $text('invalid'),
            'max' => $text('invalid'),
        ];
    }

    protected function saveGrant(Account $account, array $data): void
    {
        $groups = array_values($data['content_groups'] ?? []);

        // With the audio page off the form has no Audio tick box: a save must not take the group away.
        $had = in_array(Access::AUDIO_GROUP, Grant::where('account_id', $account->id)->first()?->content_groups ?? [], true);
        if ($had && !Service::audioEnabled()) {
            $groups[] = Access::AUDIO_GROUP;
        }

        Grant::updateOrCreate(['account_id' => $account->id], [
            'locales' => array_values($data['locales'] ?? []),
            'content_groups' => $groups,
            'reference_locale' => $data['reference_locale'] ?? null,
        ]);
    }

    /**
     * @return string[]
     */
    protected function locales(Service $service, LangFiles $files): array
    {
        return array_values(array_filter($service->loadLocales(), fn ($locale) => $files->localeExists($locale)));
    }

    protected function connection()
    {
        return DB::connection(config('translation-tool.connection'));
    }

    protected function done(Request $request, Account $account, string $what)
    {
        if ($request->expectsJson()) {
            return ['success' => true, 'translator' => $what === 'removed' ? null : $account->load('grant')];
        }

        return redirect()->route('translation-manager.translators')
            ->with('translation-manager.status', trans('translation-tool::panel.translators.' . $what, ['name' => $account->name]));
    }

}
