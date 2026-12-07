<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AR01c: one protocol year on its way to the archive ΑΡΙΑΔΝΗ (App\Services\Archive\DetachedYears; docs/ARCHIVE.md).
 * A year with no row is open. Frozen (no protocol of it is registered, moved or changed) from the lock request on;
 * hidden (gone from every list, search and page of ΘΗΣΕΑΣ) once locked; removed for good after the second step (AR01b).
 * The row stays for ever: it is the record that the year is in ΑΡΙΑΔΝΗ, kept across restores.
 *
 * The services read the table raw (DetachedYears), never through this model, so the Protocol scope never recurses.
 */
class DetachedYear extends Model
{
    public const OPEN = 'open';
    public const LOCK_REQUESTED = 'lock_requested';
    public const LOCKING = 'locking';
    public const LOCKED = 'locked';
    public const REMOVE_REQUESTED = 'remove_requested';
    /** AR01b: the removal's check (phase A): nothing is deleted yet; «Επαναφορά» still brings the year back */
    public const REMOVE_CHECKING = 'remove_checking';

    /** Past the point of no return (removal_started_at is set): files, then rows, are being deleted */
    public const REMOVING = 'removing';
    public const REMOVED = 'removed';

    public const STATES = [self::OPEN, self::LOCK_REQUESTED, self::LOCKING, self::LOCKED, self::REMOVE_REQUESTED, self::REMOVE_CHECKING, self::REMOVING, self::REMOVED];

    /** Hidden from the application: checked against the package, then on to the removal */
    public const HIDDEN = [self::LOCKED, self::REMOVE_REQUESTED, self::REMOVE_CHECKING, self::REMOVING, self::REMOVED];

    /** Its rows (and files) may be deleted: the removal started (past its point of no return), or is done. Never the
     *  removal's check (REMOVE_CHECKING): a restore or a load during it must not delete what was not proven (AR01b review) */
    public const PURGEABLE = [self::REMOVING, self::REMOVED];

    /** A detach step is under way: a restore waits for it (FullRestores) */
    public const ACTIVE = [self::LOCK_REQUESTED, self::LOCKING, self::REMOVE_REQUESTED, self::REMOVE_CHECKING, self::REMOVING];

    protected $guarded = ['id'];

    protected $casts = [
        'year' => 'integer',
        'package_id' => 'integer',
        'package_counts' => 'array',
        'confirmations' => 'array',
        'removed_counts' => 'array',
        'backup_id' => 'integer',
        'requested_at' => 'immutable_datetime',
        'locked_at' => 'immutable_datetime',
        'remove_after' => 'immutable_datetime',
        'unlocked_at' => 'immutable_datetime',
        'remove_requested_at' => 'immutable_datetime',
        'removal_started_at' => 'immutable_datetime',
        'removed_at' => 'immutable_datetime',
        'released_at' => 'immutable_datetime',
        'released_bytes' => 'integer',
        'blocked' => 'boolean',
        'attempts' => 'integer',   // AR01b
        'cancel_requested_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
    ];

    public function frozen(): bool
    {
        return $this->state !== self::OPEN;
    }

    public function hidden(): bool
    {
        return in_array($this->state, self::HIDDEN, true);
    }

    public function purgeable(): bool
    {
        return in_array($this->state, self::PURGEABLE, true);
    }

    /** Past the point of no return: the removal has started deleting */
    public function oneWay(): bool
    {
        return $this->removal_started_at !== null;
    }
}
