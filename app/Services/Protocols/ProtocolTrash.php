<?php

namespace App\Services\Protocols;

use App\Services\Audit\AuditLog;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\Protocol;
use App\Models\TrashedProtocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Support\Roles;
use App\Services\Attachments\Trash;
use App\Services\Mail\InboxMoves;
use App\Services\ProtocolNumbering;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * R4h (owner, 2026-11-24): «Διαγραφή» moves a protocol to the trash instead of deleting it.
 *
 * - trash():   a snapshot (row, assignments, the attachments trashed with it) in trashed_protocols; the protocols row
 *              goes, so its number is free again; its attachments go to the attachments' trash (R4b) with it.
 * - restore(): administrators and (S08) Υπεύθυνος Πρωτοκόλλου any protocol; Συγγραφέας and Αναθέτων only those they registered; Αναγνώστης none.
 *              It gets its own id back, and its original number if that number / year is still free, otherwise a
 *              new number (the year in use, taken under the numbering lock as on save; date = today). Its assignments
 *              and attachments come back; Παρατηρήσεις say where it came from.
 * - purge():   for good (administrators; and the daily clean-up after the attachments' retention days).
 */
final class ProtocolTrash
{
    public function __construct(private readonly Trash $files, private readonly ProtocolNumbering $numbering)
    {
    }

    public static function mayRestore(User $user, TrashedProtocol $t): bool
    {
        $role = ProtocolPolicy::role($user);
        return Roles::managesProtocols($user)   // S08: the Υπεύθυνος Πρωτοκόλλου restores anything, as the administrator
            || (in_array($role, [ProtocolPolicy::WRITER, ProtocolPolicy::ASSIGNER], true) && $t->user_id !== null && $t->user_id === (int) $user->id);
    }

    public static function mayPurge(User $user): bool
    {
        return ProtocolPolicy::role($user) === ProtocolPolicy::ADMIN;
    }

    /** May open the trash at all (its protocols tab) */
    public static function mayOpen(User $user): bool
    {
        return Roles::writes($user);
    }

    /** The trashed protocols this user sees: administrators and Υπεύθυνος Πρωτοκόλλου all, others only those they may restore */
    public static function visibleTo(User $user): Builder
    {
        $q = TrashedProtocol::query();
        // AR01c: the deleted protocols of a year detached to ΑΡΙΑΔΝΗ are in its package, not in the trash
        if (($hidden = \App\Services\Archive\DetachedYears::hidden()) !== []) {
            $q->whereNotIn('trashed_protocols.etos', $hidden);
        }
        if (! Roles::managesProtocols($user)) {
            self::mayOpen($user) ? $q->where('user_id', $user->id) : $q->whereRaw('1 = 0');
        }
        return $q;
    }

    public function trash(User $by, Protocol $protocol): TrashedProtocol
    {
        \App\Services\Archive\DetachedYears::assertWritable((int) $protocol->etos);   // AR01c
        $label = $this->files->label($protocol);
        $t = DB::transaction(function () use ($by, $protocol, $label) {
            $attachments = [];
            foreach (Attachment::withTrashed()->where('protocol_id', $protocol->id)->get() as $a) {
                if ($a->trashed()) {
                    $a->protocol_label ??= $label;   // trashed before, on its own: stays there, does not come back with it
                    $a->saveQuietly();
                } else {
                    $this->files->trash($a, $by, $label);
                    $attachments[] = $a->id;
                }
            }
            $row = DB::table('protocols')->where('id', $protocol->id)->first();
            $t = TrashedProtocol::create([
                'protocol_id' => $protocol->id,
                'protocolnum' => (int) $protocol->protocolnum,
                'etos' => (int) $protocol->etos,
                'protocoldate' => $protocol->dateOf('protocoldate')?->format('Y-m-d'),
                'thema' => $protocol->thema,
                'fakelos' => $protocol->fakelos,
                'user_id' => $protocol->user_id,
                'data' => [
                    'protocol' => (array) $row,
                    'assignments' => DB::table('protocol_assignments')->where('protocol_id', $protocol->id)->get()->map(fn ($r) => (array) $r)->all(),
                    'attachments' => $attachments,
                    'inbox_move' => InboxMoves::takeWith((int) $protocol->id),   // R5zk: its e-mail still waited to be moved
                ],
                'deleted_by' => $by->id,
                'deleted_at' => Carbon::now(),
            ]);
            DB::table('protocol_assignments')->where('protocol_id', $protocol->id)->delete();
            DB::table('protocols')->where('id', $protocol->id)->delete();
            return $t;
        });
        // X01: the row leaves with a query (its snapshot is the trash's)
        AuditLog::protocol('trashed', $protocol, ['attachments' => count($t->data['attachments'] ?? [])], $by);

        return $t;
    }

    /**
     * @return array{protocol: Protocol, newNumber: bool, original: string, failed: int} failed: files that did not come back
     * @throws AuthorizationException
     */
    public function restore(User $by, TrashedProtocol $t): array
    {
        if (! self::mayRestore($by, $t)) {
            throw new AuthorizationException('Δεν επιτρέπεται η επαναφορά αυτού του πρωτοκόλλου.');
        }
        // AR01c: a deleted protocol of a frozen year stays as it is (also not «with a new number in the year in use»)
        \App\Services\Archive\DetachedYears::assertWritable((int) $t->etos);
        $original = $t->label();
        $row = $t->data['protocol'] ?? [];
        $newNumber = false;
        $protocol = $this->numbering->locked(function () use ($by, $t, $row, &$newNumber) {
            if (DB::table('protocols')->where('id', $t->protocol_id)->exists()) {
                throw new \RuntimeException("protocol id {$t->protocol_id} is in use");
            }
            $values = $row;
            $taken = Protocol::allYears()->where('etos', $t->etos)->where('protocolnum', $t->protocolnum)->lockForUpdate()->exists();
            if ($taken) {
                $newNumber = true;
                $year = (int) (Config::getConfigValueOf('yearInUse') ?: Carbon::now()->year);
                $values['etos'] = $year;
                $values['protocolnum'] = $this->numbering->nextWithin($year);   // Z50: none past 999999; the trash item stays
                $values['protocoldate'] = Carbon::now()->format('Y-m-d');
            }
            $date = $t->protocoldate?->format('d/m/Y') ?? '—';
            $note = 'Επαναφορά από τον κάδο ' . Carbon::now()->format('d/m/Y H:i') . " ({$by->name}) — αρχικός αρ. πρωτ. {$t->label()}, ημ/νία $date";
            $values['paratiriseis'] = trim(trim((string) ($row['paratiriseis'] ?? '')) . "\n" . $note);
            $values['id'] = $t->protocol_id;
            $values['updated_at'] = Carbon::now();
            DB::table('protocols')->insert($values);
            foreach ($t->data['assignments'] ?? [] as $a) {
                unset($a['id']);
                DB::table('protocol_assignments')->insert(['protocol_id' => $t->protocol_id] + $a);
            }
            if (is_array($t->data['inbox_move'] ?? null)) {
                InboxMoves::putBack($t->data['inbox_move']);
            }
            $t->delete();
            return Protocol::findOrFail($t->protocol_id);
        });
        $failed = 0;
        foreach (Attachment::onlyTrashed()->whereIn('id', $t->data['attachments'] ?? [])->where('protocol_id', $protocol->id)->get() as $a) {
            try {
                $back = $this->files->restore($a);
            } catch (\Throwable $e) {   // a disk may throw instead of answering false
                report($e);
                $back = false;
            }
            if (! $back) {
                // review of R4h: it stays in the files' trash (its protocol is back, so it can be restored there),
                // counted from today so the daily clean-up does not take it soon
                $failed++;
                \Illuminate\Support\Facades\DB::table('attachments')->where('id', $a->id)->update(['deleted_at' => Carbon::now()]);
            }
        }
        AuditLog::protocol('restored', $protocol, array_filter(['was' => $newNumber ? $original : null, 'files_not_back' => $failed]), $by);

        return ['protocol' => $protocol, 'newNumber' => $newNumber, 'original' => $original, 'failed' => $failed];
    }

    /**
     * For good: the snapshot and the attachments that were trashed with it. Returns how many files stayed in the files'
     * trash: another live row's only copy that could not be given back (Z33, R8; Trash::purge()).
     */
    public function purge(TrashedProtocol $t): int
    {
        \App\Services\Archive\DetachedYears::assertWritable((int) $t->etos);   // AR01c
        $kept = 0;
        foreach ($t->attachments()->get() as $a) {
            $kept += $this->files->purge($a) ? 0 : 1;
        }
        $t->delete();
        AuditLog::record('purged', 'protocol', (int) $t->protocol_id, (int) $t->protocol_id, null, ['ref' => $t->label()]);
        return $kept;
    }

    /** The daily clean-up: protocols in the trash for longer than the retention days (as attachments). */
    public function purgeExpired(?Carbon $now = null): int
    {
        $days = $this->files->retentionDays();
        if ($days === 0) {
            return 0;
        }
        $count = 0;
        // X01: the application's own clean-up, not the user whose request runs it (a closure, not fn: $count by reference)
        AuditLog::asSystem(function () use ($now, $days, &$count) {
            // AR01c: a frozen year's deleted protocols stay (its digest must not change)
            TrashedProtocol::where('deleted_at', '<', ($now ?? Carbon::now())->copy()->subDays($days))
                ->when(($frozen = \App\Services\Archive\DetachedYears::frozen()) !== [], fn ($q) => $q->whereNotIn('etos', $frozen))->orderBy('id')
                ->chunkById(100, function ($rows) use (&$count) {
                    foreach ($rows as $t) {
                        // Z33 (R8): one that fails never stops the clean-up of the others
                        try {
                            $this->purge($t);
                            $count++;
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                });
        });
        return $count;
    }

    public function purgeDate(TrashedProtocol $t): ?Carbon
    {
        $days = $this->files->retentionDays();
        return $days === 0 || ! $t->deleted_at ? null : $t->deleted_at->copy()->addDays($days);
    }
}
