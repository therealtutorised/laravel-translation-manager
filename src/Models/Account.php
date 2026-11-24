<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A translator's account. It belongs to the tool, not to the application:
 * translators sign in on the tool's own page and never exist as users of the
 * application. Shared by every application that uses the tables.
 *
 * @property integer $id
 * @property string  $name
 * @property string  $username
 * @property string  $password
 */
class Account extends Authenticatable
{

    /** The auth guard the package registers for these accounts. */
    const GUARD = 'translation-manager';

    protected $table = 'tm_accounts';
    protected $fillable = ['name', 'username', 'password'];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['password' => 'hashed'];

    public function getConnectionName()
    {
        return config('translation-manager.connection');
    }

    public function grant()
    {
        return $this->hasOne(Grant::class, 'account_id');
    }

}
