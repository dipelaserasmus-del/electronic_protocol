<?php

namespace App\Services\Integrity\Rules;

use App\Models\Protocol;
use App\Models\User;
use App\Services\Integrity\Finding;
use App\Services\Integrity\Rule;
use App\Services\Protocols\ProtocolWriter;
use Carbon\CarbonImmutable;

/**
 * A09 (owner, 2026-11-30): the protocols of the range without a folder, a check of their own. Owner (2026-11-18): a
 * protocol without a folder is on hold until its content reaches the department, not an error; so the list's
 * «Έλεγχοι» line does not count it (the list flags a missing folder itself, R2n). The «ΕΛΕΥΘΕΡΟ» placeholder is left
 * out (a reserved number, empty on purpose), as in MissingAttachmentRule. A10: Εκκρεμότητες (PendingRule) no longer
 * counts a missing folder, so such a protocol is in this check only.
 */
final class NoFolderRule implements Rule
{
    public function key(): string
    {
        return 'nofolder';
    }

    public function title(): string
    {
        return 'Χωρίς φάκελο';
    }

    public function explanation(): string
    {
        return 'Πρωτόκολλα χωρίς φάκελο (εκτός από το «ΕΛΕΥΘΕΡΟ»). Περιμένουν το περιεχόμενό τους· όταν έρθει, '
            .'συμπληρώστε τον φάκελο.';
    }

    public function inList(): bool
    {
        return false;
    }

    public function findings(CarbonImmutable $from, CarbonImmutable $to, ?User $viewer = null): array
    {
        return Protocol::whereBetween('protocoldate', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($w) => $w->whereNull('fakelos')->orWhere('fakelos', ''))
            ->orderBy('etos')->orderBy('protocolnum')->get()
            ->reject(fn (Protocol $p) => ProtocolWriter::isPlaceholder($p))
            ->map(fn (Protocol $p) => Finding::about($p, 'Δεν έχει φάκελο.'))
            ->values()->all();
    }
}
