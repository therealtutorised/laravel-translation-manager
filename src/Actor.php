<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Account;

/**
 * Who makes a change: a translator account, an application user, or nobody
 * for the tool's own work. The type keeps the two kinds of ids apart.
 */
class Actor
{

    /** An application user, through the application's own sign-in. */
    const USER = 'user';
    /** A translator account of the tool. */
    const TRANSLATOR = 'translator';

    /** What the "edited by" filters accept: a person's type and id. */
    const KEY_PATTERN = '/^(user|translator):[1-9][0-9]{0,18}$/';

    public function __construct(public ?int $id = null, public ?string $name = null, public ?string $type = null)
    {
    }

    /**
     * One string for a person in the filters, since a translator account and
     * an application user can have the same id.
     */
    public static function key(?string $type, int $id): string
    {
        return ($type ?? self::USER) . ':' . $id;
    }

    /**
     * @return array{0: string, 1: int}  Type and id of a key that matched KEY_PATTERN.
     */
    public static function splitKey(string $key): array
    {
        [$type, $id] = explode(':', $key, 2);

        return [$type, (int) $id];
    }

    public static function current(): self
    {
        $translator = auth()->guard(Account::GUARD)->user();
        if ($translator instanceof Account) {
            return new self((int) $translator->id, $translator->name, self::TRANSLATOR);
        }

        $user = auth()->user();
        if ($user === null) {
            return new self;
        }

        $name = $user->{config('translation-manager.user_name_attribute', 'name')} ?? null;

        return new self((int) $user->getAuthIdentifier(), $name === null ? null : (string) $name, self::USER);
    }

}
