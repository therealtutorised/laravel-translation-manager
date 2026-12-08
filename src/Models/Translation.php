<?php 

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One text: a key of a lang file in one language.
 *
 * @property integer $id
 * @property string  $app
 * @property string  $locale
 * @property string  $group
 * @property string  $key
 * @property string|null  $value
 * @property string|null  $base_value
 * @property string  $status
 * @property boolean $ai
 * @property integer|null $changed_by
 * @property string|null  $changed_by_name
 * @property \Carbon\Carbon|null $changed_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Translation extends Model{

    /** Same as the lang file and version control. */
    const STATUS_SAVED = 'saved';
    /** Written to the lang file, not committed yet. */
    const STATUS_PUBLISHED = 'published';
    /** The lang file holds a third text; a person decides. */
    const STATUS_CONFLICT = 'conflict';
    /**
     * A person deleted the key. The row stays as a marker: `value` is the
     * text it had, `base_value` the text version control still holds.
     */
    const STATUS_DELETED = 'deleted';
    /**
     * A person deleted the key for good, while version control still holds
     * it. The row has no text any more and can't be restored; it stays only
     * so that a deploy doesn't bring the key back, and goes with the commit.
     */
    const STATUS_PURGED = 'purged';

    /** The statuses of a key that is no text any more. */
    const GONE = [self::STATUS_DELETED, self::STATUS_PURGED];

    protected $table = 'tm_translations';
    protected $guarded = ['id', 'created_at', 'updated_at'];
    protected $casts = ['ai' => 'boolean', 'changed_at' => 'datetime'];
    protected $attributes = ['status' => self::STATUS_SAVED, 'ai' => false];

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

        // Deleted keys are no texts: only the code that deletes and restores asks for them.
        static::addGlobalScope('alive', function (Builder $query) {
            $query->whereNotIn($query->getModel()->getTable() . '.status', self::GONE);
        });

        static::creating(function (Model $model) {
            $model->app = config('translation-tool.app');
        });
    }

    public function scopeWithDeleted($query)
    {
        return $query->withoutGlobalScope('alive');
    }

    /**
     * The deleted keys a person can still restore.
     */
    public function scopeOnlyDeleted($query)
    {
        return $query->withoutGlobalScope('alive')->where('status', self::STATUS_DELETED);
    }

    /**
     * What this server has changed and version control doesn't hold yet:
     * texts written into the lang files, and deleted keys it still has.
     */
    public function scopeWaiting($query)
    {
        return $query->withoutGlobalScope('alive')->where(function ($query) {
            $query->where(fn ($query) => $query->where('status', self::STATUS_PUBLISHED)->whereNotNull('value'))
                ->orWhere(fn ($query) => $query->whereIn('status', self::GONE)->whereNotNull('base_value'));
        });
    }

    public function scopeOfTranslatedGroup($query, $group)
    {
        return $query->where('group', $group)->whereNotNull('value');
    }

    public function scopeOrderByGroupKeys($query, $ordered) 
    {
        if ($ordered) {
            $query->orderBy('group')->orderBy('key');
        }

        return $query;
    }

}
