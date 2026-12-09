<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The place an admin gave a key among the keys of its file.
 *
 * @property integer $id
 * @property string  $app
 * @property string  $group
 * @property string  $key
 * @property integer $position
 */
class KeyPosition extends Model
{

    public $timestamps = false;

    protected $table = 'tm_key_order';
    protected $guarded = ['id'];
    protected $casts = ['position' => 'integer'];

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
    }

}
