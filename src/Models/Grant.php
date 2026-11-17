<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one translator may edit: languages × content groups. Shared by every
 * application that uses the tables, so it has no app scope.
 *
 * @property integer $id
 * @property integer $user_id
 * @property string[] $locales
 * @property string[] $content_groups
 * @property string|null $reference_locale
 */
class Grant extends Model
{

    protected $table = 'tm_grants';
    protected $guarded = ['id', 'created_at', 'updated_at'];
    protected $casts = ['user_id' => 'integer', 'locales' => 'array', 'content_groups' => 'array'];

    public function getConnectionName()
    {
        return config('translation-manager.connection');
    }

}
