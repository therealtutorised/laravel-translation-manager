<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Grant;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * What the signed-in user may see and edit.
 *
 * Admins and translators are told apart by the application's gates
 * `translation-manager.admin` and `translation-manager.translator`.
 * A translator also needs a grant. Everything is checked on each request,
 * so a removed grant takes effect at once.
 */
class Access
{

    /** @var array<int, array{admin: bool, grant: Grant|null}>  By user id, for this instance only. */
    protected array $users = [];

    public function __construct(protected Gate $gate, protected ContentGroups $contentGroups)
    {
    }

    public function isAdmin(): bool
    {
        return $this->current()['admin'];
    }

    public function grant(): ?Grant
    {
        return $this->current()['grant'];
    }

    /**
     * The gates and the grant, asked once: a page checks every key it shows.
     *
     * @return array{admin: bool, grant: Grant|null}
     */
    protected function current(): array
    {
        $user = auth()->user();
        if ($user === null) {
            return ['admin' => false, 'grant' => null];
        }

        $id = (int) $user->getAuthIdentifier();

        if (!isset($this->users[$id])) {
            $admin = $this->gate->allows('translation-manager.admin');
            $this->users[$id] = [
                'admin' => $admin,
                'grant' => !$admin && $this->gate->allows('translation-manager.translator')
                    ? Grant::where('user_id', $id)->first()
                    : null,
            ];
        }

        return $this->users[$id];
    }

    public function allowed(): bool
    {
        return $this->isAdmin() || $this->grant() !== null;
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

    public function canSeeFile(string $file): bool
    {
        return $this->isAdmin()
            || array_intersect($this->contentGroups->inFile($file), $this->grant()?->content_groups ?? []) !== [];
    }

    /**
     * The languages shown: all for admins; for translators the source, their
     * reference language and their own.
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
