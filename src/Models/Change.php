<?php

namespace HighSolutions\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the change log: what happened to a text, who did it and when.
 *
 * @property integer $id
 * @property string  $app
 * @property string  $locale
 * @property string  $group
 * @property string  $key
 * @property string  $action
 * @property string|null  $old_value
 * @property string|null  $new_value
 * @property integer|null $user_id
 * @property string|null  $user_name
 * @property \Carbon\Carbon $created_at
 */
class Change extends Model
{

    /** A person changed the text. */
    const ACTION_EDIT = 'edit';
    /** A key was added without a text. */
    const ACTION_ADD = 'add';
    /** The tool wrote its text back after the lang file was reset. */
    const ACTION_RESTORE = 'restore';
    /** The lang file held a third text. */
    const ACTION_CONFLICT = 'conflict';
    /** Version control now holds the tool's text. */
    const ACTION_COMMITTED = 'committed';
    /** A person settled a conflict by writing a text over the file's. */
    const ACTION_RESOLVE = 'resolve';
    /** A person took over the lang file's text; the tool wrote nothing. */
    const ACTION_KEEP = 'keep';

    /** A machine translation filled a missing text. */
    const ACTION_AI = 'ai';
    /** A person kept a machine translation as it is. */
    const ACTION_CONFIRM = 'confirm';

    /** A person deleted the key; the old text is kept here and in the deleted row. */
    const ACTION_DELETE = 'delete';
    /** A person restored a deleted key. */
    const ACTION_UNDELETE = 'undelete';
    /** A person deleted a deleted key for good: it can no longer be restored. */
    const ACTION_PURGE = 'purge';
    /** The tool removed a deleted key again after the lang file was reset. */
    const ACTION_REMOVE = 'remove';

    /** Actions that put a text of the tool into a lang file. */
    const WRITES = [self::ACTION_EDIT, self::ACTION_RESOLVE, self::ACTION_AI];

    /** Actions of the tool that leave a text as it was: they say where it is kept, not what it says. */
    const BOOKKEEPING = [self::ACTION_RESTORE, self::ACTION_COMMITTED, self::ACTION_REMOVE];

    const UPDATED_AT = null;

    protected $table = 'tm_changes';
    protected $guarded = ['id'];

    public function getConnectionName()
    {
        return config('translation-tool.connection');
    }

    /**
     * The name of the label the pages show for this line, under
     * `panel.actions`. A removal that reached version control has a label of
     * its own: the line is logged as `committed` with no new text, and under
     * the label of a committed text it reads as a text that was emptied.
     */
    public function labelKey(): string
    {
        return $this->action === self::ACTION_COMMITTED && $this->new_value === null ? 'committedRemoval' : $this->action;
    }

    protected static function booted()
    {
        static::addGlobalScope('app', function (Builder $query) {
            $query->where($query->getModel()->getTable() . '.app', config('translation-tool.app'));
        });
    }

}
