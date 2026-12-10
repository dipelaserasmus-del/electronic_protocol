<?php

namespace App\Policies;

use App\Models\Config;
use App\Models\Protocol;
use App\Models\User;
use App\Support\Assignments;
use App\Support\Roles;

/**
 * S02: single source of truth for who may see / change a protocol and its attachments.
 *
 * Roles: Διαχειριστής (admin), Υπεύθυνος Πρωτοκόλλου (manager, S08), Αναθέτων (assigner), Συγγραφέας (writer),
 * Αναγνώστης (reader). The manager has the administrator's powers over protocols (App\Support\Roles).
 * Setting "limitProtocolAccessList": writers and readers only see protocols they created or that are
 * assigned to them for διεκπεραίωση (d) or ενημέρωση (e).
 */
class ProtocolPolicy
{
    public const ADMIN = 'Διαχειριστής';
    public const MANAGER = Roles::MANAGER;
    public const ASSIGNER = 'Αναθέτων';
    public const WRITER = 'Συγγραφέας';
    public const READER = 'Αναγνώστης';

    public static function role(User $user): ?string
    {
        return $user->role?->role;
    }

    /**
     * Question 18 (owner, 2026-12-10: «readers may not move the stamp»; Z35 P1): who may choose the stamp's place and
     * opacity on one file (R4n, R4p), which changes the stamped copy every user sees: everyone who may see the
     * protocol except a reader.
     */
    public static function mayPlaceStamp(User $user): bool
    {
        return self::role($user) !== self::READER;
    }

    /** Is this user restricted to "own / assigned" protocols? */
    public static function isLimited(User $user): bool
    {
        return (bool) Config::getConfigValueOf('limitProtocolAccessList')
            && in_array(self::role($user), [self::WRITER, self::READER], true);
    }

    /**
     * User ids assigned for type d (διεκπεραίωση) or e (ενημέρωση). D02: read from protocol_assignments; a protocol
     * not saved yet, or the form for "copy as new" (id cleared), has no rows, so its text "d14,e10" is read instead.
     */
    public static function assignedIds(Protocol $protocol, string $type): array
    {
        $rows = $protocol->exists && $protocol->getKey() !== null
            ? $protocol->assignments->map(fn ($a) => ['user_id' => $a->user_id, 'type' => $a->type])->all()
            : Assignments::parse($protocol->diekperaiosi);
        return array_values(array_map(fn ($a) => (int) $a['user_id'], array_filter($rows, fn ($a) => $a['type'] === $type)));
    }

    public static function isAssigned(User $user, Protocol $protocol, ?string $type = null): bool
    {
        $types = $type ? [$type] : ['d', 'e'];
        foreach ($types as $t) {
            if (in_array((int) $user->id, self::assignedIds($protocol, $t), true)) {
                return true;
            }
        }
        return false;
    }

    public function view(User $user, Protocol $protocol): bool
    {
        if (!self::isLimited($user)) {
            return true;
        }
        return (int) $protocol->user_id === (int) $user->id || self::isAssigned($user, $protocol);
    }

    /**
     * Save changes / delete attachments. Mirrors the form's rules for writers:
     * setting allowWriterUpdateProtocol 0 = writers can't edit, 1 = only their own entries, 2 = all.
     * The finer rules (time limit, which parts of the form) are in App\Services\Protocols\ProtocolAccess (R1a).
     */
    public function update(User $user, Protocol $protocol): bool
    {
        $role = self::role($user);
        if ($role === self::READER || !$this->view($user, $protocol)) {
            return false;
        }
        // the administrator and (S08) the Υπεύθυνος Πρωτοκόλλου: every protocol, whatever the edit settings
        if (in_array($role, [self::WRITER, self::ASSIGNER], true)) {
            // same exceptions as the form (ProtocolController::index):
            // - a protocol without subject is open to everyone who can write
            // - the user assigned for διεκπεραίωση may save (the assignment adds the outgoing fields and the done
            //   date to what they may change anyway, S07; R1a enforces which fields on the server too, ProtocolAccess)
            if (!$protocol->thema || self::isAssigned($user, $protocol, 'd')) {
                return true;
            }
            $allow = (int) Config::getConfigValueOf('allowWriterUpdateProtocol');
            if ($allow === 0) {
                return false;
            }
            if ($allow === 1 && (int) $protocol->user_id !== (int) $user->id) {
                return false;
            }
        }
        return true;
    }

    /** R1j (owner, 2026-11-20): a new protocol (or a copy as new): everyone but readers, who only view. */
    public function create(User $user): bool
    {
        return self::role($user) !== self::READER;
    }

    /**
     * Deleting a whole protocol: administrators and (S08) the Υπεύθυνος Πρωτοκόλλου. The form shows the button only
     * with the number unlocked (ProtocolAccess::$canDelete), and ProtocolWriter::delete() asks both.
     */
    public function delete(User $user, Protocol $protocol): bool
    {
        return Roles::managesProtocols($user);
    }

    /** Assign for διεκπεραίωση / ενημέρωση: administrators, Υπεύθυνος Πρωτοκόλλου and assigners (as in the form). */
    public function assign(User $user, Protocol $protocol): bool
    {
        return Roles::assigns($user);
    }

    /** Mark as διεκπεραιωμένο: administrators, Υπεύθυνος Πρωτοκόλλου, assigners, the user assigned for διεκπεραίωση, or the creator. */
    public function complete(User $user, Protocol $protocol): bool
    {
        if (!$this->view($user, $protocol)) {
            return false;
        }
        return Roles::assigns($user)
            || self::isAssigned($user, $protocol, 'd')
            || (int) $protocol->user_id === (int) $user->id;
    }
}
