<?php

namespace App\Services\Attachments;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\Protocol;
use App\Models\User;
use Carbon\Carbon;
use App\Policies\ProtocolPolicy;
use App\Services\Protocols\ProtocolAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * R4b: the attachments' trash ("Κάδος"). A trashed attachment keeps its file under trash/ for a number of days
 * (setting trashRetentionDays, default 30; 0 = until emptied by hand; files trashed before R4b count from the day it
 * was installed, trashRetentionStart), can be restored to its protocol, and is then deleted for good, by hand or by
 * the daily clean-up.
 *
 * Before R4b: the file was moved to trash/ but the row kept its arxeio/ path; a file already in trash/ under the same
 * name was deleted to make room; the attachments of a deleted protocol were deleted at once.
 */
final class Trash
{
    public const DEFAULT_DAYS = 30;

    /**
     * R4s: the trashed files this user sees. Administrators and (S08) Υπεύθυνος Πρωτοκόλλου all; writers and assigners only the ones they deleted
     * themselves (they were told «μεταφέρθηκε στον κάδο» and must find it there); everyone else none.
     */
    public static function visibleTo(?User $user): Builder
    {
        // AR01c: the files of a year detached to ΑΡΙΑΔΝΗ are in its package, not in the trash
        $q = \App\Services\Archive\DetachedYears::excludeAttachments(Attachment::onlyTrashed());
        $role = $user ? ProtocolPolicy::role($user) : null;
        if (\App\Support\Roles::managesProtocols($user)) {
            return $q;
        }
        return in_array($role, [ProtocolPolicy::WRITER, ProtocolPolicy::ASSIGNER], true)
            ? $q->where('deleted_by', $user->id)
            : $q->whereRaw('1 = 0');
    }

    /** R4s: may see (and download) this trashed file */
    public static function maySee(?User $user, Attachment $a): bool
    {
        return $a->trashed() && self::visibleTo($user)->whereKey($a->id)->exists();
    }

    /**
     * R4s: may put it back. Administrators and (S08) Υπεύθυνος Πρωτοκόλλου any; writers and assigners the files they deleted, while they may still
     * edit its protocol (the same rule as deleting it, ProtocolWriter::removeAttachment()).
     */
    public static function mayRestore(?User $user, Attachment $a): bool
    {
        if (! $user || ! self::maySee($user, $a)) {
            return false;
        }
        if (\App\Support\Roles::managesProtocols($user)) {
            return true;
        }
        $protocol = $a->protocol;
        return $protocol !== null && ProtocolAccess::for($user, $protocol)->canSave && Gate::forUser($user)->allows('update', $protocol);
    }

    public function retentionDays(): int
    {
        $v = Config::getConfigValueOf('trashRetentionDays');
        return $v === null || $v === '' ? self::DEFAULT_DAYS : max(0, (int) $v);
    }

    /** Move to the trash. $label: the protocol, when the protocol itself is being deleted. */
    public function trash(Attachment $a, ?User $by = null, ?string $label = null): void
    {
        if ($a->trashed()) {
            return;
        }
        \App\Services\Archive\DetachedYears::assertAttachmentWritable($a);   // AR01c: saved quietly, no model event sees it
        $path = (string) $a->savedPath;
        if ($path !== '' && Storage::exists($path)) {
            $target = \App\Support\FileNames::available(preg_replace('~^arxeio/~', 'trash/', $path) === $path ? 'trash/' . $path : preg_replace('~^arxeio/~', 'trash/', $path));
            // Z33 (C33): old rows can share a path (5/2025 and 5/2026 of one date and folder, before Z17b): the file
            // another live row points to is copied, not moved, so that row keeps its file
            $shared = Attachment::where('savedPath', $path)->whereKeyNot($a->id)->exists();
            if ($shared ? Storage::copy($path, $target) : Storage::move($path, $target)) {   // a failed move leaves the file where it was, and the row says so
                $a->trashed_from = $path;
                $a->savedPath = $target;
            }
        }
        $a->protocol_label = $label ?? $a->protocol_label ?? $this->label($a->protocol);
        $a->deleted_by = $by?->id ?? auth()->id();
        $a->deleted_at = $a->freshTimestamp();
        $a->saveQuietly();   // the model's soft-delete event would set deleted_by from the session
        \App\Services\Stamp\StampedCopy::forget($a);   // Z33 (C10): that event forgot the stamped copy; saved quietly, it never ran
        \App\Services\Audit\AuditLog::record('trashed', 'attachment', (int) $a->id, $a->auditProtocolId(), null, $a->auditContext(), $by);   // X01: saved quietly
    }

    /** Back to its protocol (which must still exist), at its old path or next to it if that name is taken now. */
    public function restore(Attachment $a): bool
    {
        if (! $a->trashed() || ! Protocol::whereKey($a->protocol_id)->exists()) {
            return false;
        }
        \App\Services\Archive\DetachedYears::assertAttachmentWritable($a);   // AR01c
        $current = $this->fileInTrash($a);
        $original = $a->trashed_from ?: (string) $a->savedPath;   // before R4b the row kept its old path
        if ($current !== null && $original !== '' && $current !== $original) {
            $original = \App\Support\FileNames::available($original);
            if (! Storage::move($current, $original)) {
                return false;
            }
            $a->savedPath = $original;
        }
        $a->trashed_from = null;
        $a->deleted_by = null;
        $a->deleted_at = null;
        $a->save();
        return true;
    }

    /**
     * Delete for good: the file and the row. False: kept in the trash, row and file, because the file is another live
     * row's only copy and could not be given back to it (Z33, R8); the next clean-up tries again.
     */
    public function purge(Attachment $a): bool
    {
        \App\Services\Archive\DetachedYears::assertAttachmentWritable($a);   // AR01c
        $path = $a->trashed() ? $this->fileInTrash($a) : $a->storedFilePath();
        $from = $a->trashed() ? (string) $a->trashed_from : '';
        if ($path !== null && $from !== '' && $from !== $path && ! Storage::exists($from)
            && Attachment::where('savedPath', $from)->whereKeyNot($a->id)->exists()) {
            // Z33 (C33): moved here before Z33 while another live row still pointed to it: that row's only copy, given back
            try {
                $back = Storage::move($path, $from);   // false, or a throw when its folder can not be made again
            } catch (\Throwable $e) {
                report($e);
                $back = false;
            }
            if (! $back) {
                return false;   // Z33 (R8): the row stays with it (deleted, the file would stay in trash/ with no row)
            }
        } elseif ($path !== null && ! Attachment::where('savedPath', $path)->where('id', '!=', $a->id)->exists()) {
            // never a file another (live) attachment points to (review of R4b: rows trashed before R4b can share a name)
            Storage::delete($path);
        }
        \App\Services\Stamp\StampedCopy::forget($a);   // Z33 (C10): deleted for good, its stamped copy too
        $a->forceDelete();
        return true;
    }

    /**
     * The file of a trashed attachment, only if it is in trash/. Rows trashed before R4b still say arxeio/…: their
     * file is looked for in trash/ only, never at the arxeio/ path, which may belong to a live attachment by now.
     */
    public function fileInTrash(Attachment $a): ?string
    {
        $path = (string) $a->savedPath;
        if (! str_starts_with($path, 'trash/')) {
            $path = preg_replace('~^arxeio/~', 'trash/', $path) ?? '';
        }
        return $path !== '' && str_starts_with($path, 'trash/') && Storage::exists($path) ? $path : null;
    }

    /** The daily clean-up: attachments in the trash for longer than the retention. Returns how many were deleted. */
    public function purgeExpired(?Carbon $now = null): int
    {
        // Z33 (C10): stamped copies left by files trashed or deleted before Z33 (only live files have one now)
        \App\Services\Stamp\StampedCopy::forgetOrphans();
        $days = $this->retentionDays();
        if ($days === 0) {
            return 0;
        }
        $limit = ($now ?? Carbon::now())->copy()->subDays($days);
        $start = $this->start();
        if ($start && $start->greaterThanOrEqualTo($limit)) {
            return 0;   // everything in the trash counts from the start day, which is not $days ago yet
        }
        $count = 0;
        // X01: the application's own clean-up, not the user whose request runs it (a closure, not fn: $count by reference)
        \App\Services\Audit\AuditLog::asSystem(function () use ($limit, &$count) {
            // AR01c: a frozen year's files stay (its digest must not change)
            \App\Services\Archive\DetachedYears::excludeAttachments(Attachment::onlyTrashed(), frozen: true)->where('deleted_at', '<', $limit)->orderBy('id')->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $a) {
                    // Z33 (R8): one row that fails never stops the clean-up of the others (it stays, tried again tomorrow)
                    try {
                        $count += $this->purge($a) ? 1 : 0;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        });
        return $count;
    }

    /** When it will be deleted for good (null: kept until emptied by hand). */
    public function purgeDate(Attachment $a): ?Carbon
    {
        $days = $this->retentionDays();
        if ($days === 0 || ! $a->deleted_at) {
            return null;
        }
        $from = $a->deleted_at->copy();
        if (($start = $this->start()) && $start->greaterThan($from)) {
            $from = $start->copy();   // trashed before the retention existed: counted from its start
        }
        return $from->addDays($days);
    }

    /** The day the retention started (set by the R4b migration); files trashed before it count from it. */
    private function start(): ?Carbon
    {
        $v = Config::getConfigValueOf('trashRetentionStart');
        return $v ? Carbon::parse($v) : null;
    }

    public function label(?Protocol $p): ?string
    {
        if (! $p) {
            return null;
        }
        return mb_substr("{$p->protocolnum}/{$p->etos}" . ($p->thema ? " · {$p->thema}" : ''), 0, 255);
    }
}
