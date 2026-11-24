<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one translator account may edit: languages × content groups. Shared by
 * every application that uses the tables, so it has no app scope.
 *
 * @property integer $id
 * @property integer $account_id
 * @property string[] $locales
 * @property string[] $content_groups
 * @property string|null $reference_locale
 */
class Grant extends Model
{

    protected $table = 'tm_grants';
    protected $guarded = ['id', 'created_at', 'updated_at'];
    protected $casts = ['account_id' => 'integer', 'locales' => 'array', 'content_groups' => 'array'];

    public function getConnectionName()
    {
        return config('translation-manager.connection');
    }

}
