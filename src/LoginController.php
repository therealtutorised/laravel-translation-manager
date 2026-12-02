<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Translators sign in here with a translator account. Admins use the
 * application's own sign-in, so the page links there too.
 */
class LoginController extends BaseController
{

    /** Failed tries per account, from any address, before a wait. */
    const ATTEMPTS = 5;

    /** Session key: the signed-in account's password hash, hashed, so a new password ends older sessions. */
    const PASSWORD_KEY = 'translation-manager.password';

    /** The sign-in page; someone already allowed in goes to the tool. */
    public function show(Access $access)
    {
        if ($access->allowed()) {
            return redirect()->route('translation-manager.index');
        }

        return view('translation-tool::login', ['appLoginUrl' => config('translation-tool.app_login_url')]);
    }

    /** Signs a translator account in, throttled per account. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ], array_fill_keys(['required', 'string', 'max'], trans('translation-tool::panel.login.failed')));

        // Per account across addresses; folded like the database compares usernames, so "Ána" counts as "ana".
        $key = 'translation-manager-login:' . Str::lower(Str::ascii($data['username']));
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw ValidationException::withMessages([
                'username' => trans('translation-tool::panel.login.wait', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        if (!Auth::guard(Account::GUARD)->attempt(['username' => $data['username'], 'password' => $data['password']])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['username' => trans('translation-tool::panel.login.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(self::PASSWORD_KEY, self::passwordMark(Auth::guard(Account::GUARD)->user()));

        return redirect()->intended(route('translation-manager.index'));
    }

    /**
     * Ends the whole session, so a page the translator was browsing as
     * another user is signed out too.
     */
    public function logout(Request $request)
    {
        Auth::guard(Account::GUARD)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('translation-manager.login');
    }

    /**
     * Signs a translator out when an admin has set a new password since they
     * signed in, or the account is gone. Applications call it too, for pages
     * outside the tool.
     */
    public static function endStaleSession(Request $request): void
    {
        $account = Auth::guard(Account::GUARD)->user();
        if ($account instanceof Account && !hash_equals((string) $request->session()->get(self::PASSWORD_KEY), self::passwordMark($account))) {
            Auth::guard(Account::GUARD)->logout();
        }
    }

    /**
     * What the session keeps of the account's password: a hash of its hash.
     */
    public static function passwordMark(Account $account): string
    {
        return hash_hmac('sha256', (string) $account->getAuthPassword(), (string) config('app.key'));
    }

}
