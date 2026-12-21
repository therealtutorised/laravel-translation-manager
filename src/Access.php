<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Account;
use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * What the person on the page may see and edit.
 *
 * A translator signs in to the tool's own guard with a translator account and
 * edits what the account's grant lists. Admins are the application's users
 * that pass its `translation-manager.admin` gate. A signed-in translator comes
 * first: while browsing the site, the same session may also hold an
 * application user. Everything is checked on each request, so a removed grant
 * takes effect at once.
 */
class Access
{

    /** The name of the Audio group in a grant's content groups. No content group of the settings may be called this. */
    const AUDIO_GROUP = '@audio';

    /** @var array<string, array{admin: bool, translator: Account|null, grant: Grant|null}>  By person, for this instance only. */
    protected array $people = [];

    public function __construct(protected Gate $gate, protected ContentGroups $contentGroups)
    {
    }

    public function isAdmin(): bool
    {
        return $this->current()['admin'];
    }

    public function translator(): ?Account
    {
        return $this->current()['translator'];
    }

    public function grant(): ?Grant
    {
        return $this->current()['grant'];
    }

    /**
     * The gate and the grant, asked once: a page checks every key it shows.
     *
     * @return array{admin: bool, translator: Account|null, grant: Grant|null}
     */
    protected function current(): array
    {
        $translator = auth()->guard(Account::GUARD)->user();
        if ($translator instanceof Account) {
            return $this->people['t' . $translator->id] ??= [
                'admin' => false,
                'translator' => $translator,
                'grant' => Grant::where('account_id', $translator->id)->first(),
            ];
        }

        $user = auth()->user();
        if ($user === null) {
            return ['admin' => false, 'translator' => null, 'grant' => null];
        }

        return $this->people['u' . $user->getAuthIdentifier()] ??= [
            'admin' => $this->gate->allows('translation-manager.admin'),
            'translator' => null,
            'grant' => null,
        ];
    }

    /**
     * Admins and translators get in. A translator without a grant sees the
     * pages but can't change anything.
     */
    public function allowed(): bool
    {
        return $this->isAdmin() || $this->translator() !== null;
    }

    /**
     * True when nobody the tool knows is signed in, so the sign-in page helps.
     */
    public function guest(): bool
    {
        return $this->translator() === null && auth()->guest();
    }

    /**
     * True when the user may see this key and add keys like it.
     */
    public function canUseKey(string $file, string $key): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $group = $this->contentGroups->of($file, $key);

        return $group !== null && in_array($group, $this->grant()?->content_groups ?? [], true);
    }

    public function canEdit(string $locale, string $file, string $key): bool
    {
        return $this->isAdmin()
            || (in_array($locale, $this->grant()?->locales ?? [], true) && $this->canUseKey($file, $key));
    }

    /**
     * True when the person may open the audio page: admins, and translators
     * whose grant has the Audio group.
     */
    public function hasAudio(): bool
    {
        return $this->isAdmin() || in_array(self::AUDIO_GROUP, $this->grant()?->content_groups ?? [], true);
    }

    /**
     * True when the person may put a new file to a clip in this language.
     */
    public function canChangeAudio(string $locale): bool
    {
        return $this->isAdmin()
            || ($this->hasAudio() && in_array($locale, $this->grant()?->locales ?? [], true));
    }

    /**
     * Only admins delete a clip's file: nothing keeps a copy of it.
     */
    public function canDeleteAudio(): bool
    {
        return $this->isAdmin();
    }

    /**
     * The languages the person may see: all for admins; for translators the
     * source, their reference language and their own.
     *
     * @param  string[]  $all
     * @return string[]
     */
    public function locales(array $all, ?string $source): array
    {
        if ($this->isAdmin()) {
            return array_values($all);
        }

        $grant = $this->grant();
        $shown = array_merge([$source, $grant?->reference_locale], $grant?->locales ?? []);

        return array_values(array_filter($all, fn ($locale) => in_array($locale, $shown, true)));
    }

}
