<?php

namespace App\Services;

use App\Models\Config;
use App\Models\Protocol;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Protocol number rules in one place (was duplicated in ProtocolController::index/store/storeFromEmail).
 */
class ProtocolNumbering
{
    /**
     * The highest protocol number (Z17c, for a typed one; Z50, owner's answer to question 22: «999999 is already way too
     * big for realistic use», six digits is the rule for the automatic ones too)
     */
    public const MAX_NUMBER = 999999;

    /**
     * Z50 (Codex review R04): next(), or ProtocolNumbersExhausted when it is past MAX_NUMBER. Every number given
     * automatically comes from here: a new protocol (and its retries) and a restore from the trash with a new number.
     *
     * @throws ProtocolNumbersExhausted
     */
    public function nextWithin(int $etos): int
    {
        $n = $this->next($etos);
        if ($n > self::MAX_NUMBER) {
            throw new ProtocolNumbersExhausted($etos);
        }

        return $n;
    }

    /** Next free number for the year: max(number of year)+1, or the configured first number on an empty book. */
    public function next(int $etos): int
    {
        // AR01c: every row, also of the years detached to ΑΡΙΑΔΝΗ (the unique index (protocolnum, etos) sees them)
        if (Protocol::allYears()->count() === 0) {
            return (int) (Config::getConfigValueOf('firstProtocolNum') ?: 1);
        }
        if (Config::getConfigValueOf('yearInUse')) {
            return (int) Protocol::allYears()->where('etos', $etos)->max('protocolnum') + 1;
        }
        // legacy mode without yearly numbering: continue from the highest number of the latest year. Z33 (C32): not
        // from the most recently created row: a gap filled by hand, a replaced «ΕΛΕΥΘΕΡΟ» or a restore from the trash
        // is created last with a lower number, and every automatic number after it clashed («υπάρχει ήδη»)
        return (int) Protocol::allYears()->orderByDesc('etos')->orderByDesc('protocolnum')->value('protocolnum') + 1;
    }

    /**
     * R5zn: the next automatic number a number typed for this year is measured against, or null when saving a number in
     * that year does not move the automatic numbering: without numbering per year (legacy mode) next() reads only the
     * latest year, so a number in an older year never changes it (Codex review of #424).
     */
    public function nextMovedBy(int $etos): ?int
    {
        if (! Config::getConfigValueOf('yearInUse') && Protocol::allYears()->count() > 0
            && $etos < (int) Protocol::allYears()->max('etos')) {
            return null;
        }

        return $this->next($etos);
    }

    /**
     * Did the user type a number different from the one the form proposed?
     * The new-protocol form sends the proposed number in the hidden field `protocolnum_proposed`.
     */
    public function isManual(?string $submitted, ?string $proposed): bool
    {
        $submitted = trim((string) $submitted);
        return $submitted !== '' && $proposed !== null && $submitted !== trim($proposed);
    }

    /**
     * The number field is editable only for administrators (S08: and the Υπεύθυνος Πρωτοκόλλου) while "Έλεγχοι καταχώρισης" (protocolValidate)
     * is OFF (see ProtocolController::index). The server applies the same rule.
     */
    public function userMayChooseNumber(\App\Models\User $user): bool
    {
        // S08: the Υπεύθυνος Πρωτοκόλλου too, under the same switch (owner, 2026-12-05: «exactly as the admin»)
        return \App\Support\Roles::managesProtocols($user) && !Config::getConfigValueOf('protocolValidate');
    }

    public function exists(int $num, int $etos): bool
    {
        return Protocol::allYears()->where('etos', $etos)->where('protocolnum', $num)->exists();   // AR01c
    }

    /** Name of the MySQL advisory lock that serialises number allocation across all users / requests. */
    public const LOCK = 'electronic_protocol.numbering';

    /**
     * B08: allocate a number and create the protocol atomically.
     *
     * "Read max + 1, then insert" used to run without any lock, so two users saving at the same moment
     * got the same number and the second save failed (the user saw an error and lost the form).
     * Now allocation + insert run under a database-wide lock, and an unexpected duplicate (e.g. a
     * process not using the lock) is retried with the next number.
     *
     * @param int|null $manual  exact number chosen by the user, or null for "next free number"
     * @param callable(int $number): Protocol $create
     * @throws ProtocolNumberTaken when the manual number is already used
     * @throws ProtocolNumberingBusy when the lock is not free in time (nothing done)
     * @throws ProtocolNumbersExhausted when no automatic number up to MAX_NUMBER is left (nothing done)
     */
    public function create(int $etos, ?int $manual, callable $create, int $attempts = 5): Protocol
    {
        $locked = $this->acquireLock();
        try {
            $number = null;
            for ($i = 1; ; $i++) {
                // Z33 (C32): a retry moves on from the number that clashed, even if the reading gives it again
                $number = $manual ?? max($this->nextWithin($etos), $number === null ? 0 : $number + 1);
                if ($number > self::MAX_NUMBER) {
                    throw new ProtocolNumbersExhausted($etos);   // Z50: a retry past the last number
                }
                try {
                    return DB::transaction(fn () => $create($number));
                } catch (UniqueConstraintViolationException $e) {
                    if ($manual !== null) {
                        throw new ProtocolNumberTaken($manual, $etos);
                    }
                    if ($i >= $attempts) {
                        throw $e;
                    }
                }
            }
        } finally {
            if ($locked) {
                $this->releaseLock();
            }
        }
    }

    /**
     * R1a: run $fn under the same lock and in a transaction (e.g. check a number and replace the ΕΛΕΥΘΕΡΟ placeholder
     * that holds it, without another save taking the number in between).
     *
     * @throws ProtocolNumberingBusy when the lock is not free in time ($fn not called)
     */
    public function locked(callable $fn): mixed
    {
        $locked = $this->acquireLock();
        try {
            return DB::transaction($fn);
        } finally {
            if ($locked) {
                $this->releaseLock();
            }
        }
    }

    /** How long a save waits for the lock, in seconds */
    public int $lockSeconds = 15;

    /**
     * Z49 (Codex review R03): the lock taken, or ProtocolNumberingBusy and nothing done. A timeout (0) or an error (NULL)
     * used to be read as «not taken» and the work went ahead anyway, without the lock its callers rely on (the numbers
     * stayed unique by the index, but a placeholder's replacement, a restore from the trash or a year's lock did not
     * wait). Only on MySQL: other drivers have no such lock.
     *
     * @throws ProtocolNumberingBusy
     */
    private function acquireLock(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }
        if ($this->getLock() !== 1) {
            throw new ProtocolNumberingBusy();
        }
        return true;
    }

    /** GET_LOCK's answer: 1 taken, 0 timed out, null an error */
    protected function getLock(): ?int
    {
        $l = DB::selectOne('SELECT GET_LOCK(?, ?) AS l', [self::LOCK, $this->lockSeconds])->l ?? null;

        return $l === null ? null : (int) $l;
    }

    private function releaseLock(): void
    {
        DB::selectOne('SELECT RELEASE_LOCK(?) AS l', [self::LOCK]);
    }
}
