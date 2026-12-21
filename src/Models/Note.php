<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One note a person left on a file, on a key, or on a key's text in one language.
 *
 * @property integer $id
 * @property string  $app
 * @property string  $group
 * @property string|null  $key     Null for a note on the file.
 * @property string|null  $locale  Null for a note on the key in every language.
 * @property string  $body
 * @property integer|null $user_id
 * @property string|null  $user_type
 * @property string|null  $user_name
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Note extends Model
{

    protected $table = 'tm_notes';
    protected $guarded = ['id', 'created_at', 'updated_at'];

    public function getConnectionName()
    {
        return config('translation-tool.connection');
    }

    protected static function booted()
    {
        // Applications can share the table; each one sees only its own rows.
        static::addGlobalScope('app', function (Builder $query) {
            $query->where($query->getModel()->getTable() . '.app', config('translation-tool.app'));
        });

        static::creating(function (Model $model) {
            $model->app = config('translation-tool.app');
        });
    }

    /**
     * True when the note was changed after it was written.
     */
    public function edited(): bool
    {
        return $this->updated_at !== null && $this->created_at !== null && $this->updated_at->gt($this->created_at);
    }

}
