<?php

namespace App\Services\Integrity\Rules;

use App\Models\Protocol;
use App\Models\User;
use App\Services\Integrity\Finding;
use App\Services\Integrity\Rule;
use App\Services\Search\ProtocolSearch;
use Carbon\CarbonImmutable;

/**
 * A04: the pending protocols of the range: the word εκκρεμότητα in the subject (any case or accents, also
 * ΕΚΚΡΕΜΟΤΗΤΕΣ: MySQL's utf8mb4_general_ci, D05). A reminder of what is still open, not an error, so the list's
 * «Έλεγχοι» line does not count it.
 * A10 (owner, 2026-11-30): only the subject. A protocol without a folder is the check «Χωρίς φάκελο» (NoFolderRule,
 * A09), not counted twice; the search's «Έλεγχος εκκρεμοτήτων» (R3a) still finds both.
 */
final class PendingRule implements Rule
{
    public function key(): string
    {
        return 'pending';
    }

    public function title(): string
    {
        return 'Εκκρεμότητες';
    }

    public function explanation(): string
    {
        return 'Πρωτόκολλα σε αναμονή: με τη λέξη «εκκρεμότητα» στο θέμα. Όταν έρθει το περιεχόμενο, '
            .'συμπληρώστε το πρωτόκολλο. Όσα δεν έχουν φάκελο είναι στο «Χωρίς φάκελο».';
    }

    public function inList(): bool
    {
        return false;
    }

    public function findings(CarbonImmutable $from, CarbonImmutable $to, ?User $viewer = null): array
    {
        return Protocol::whereBetween('protocoldate', [$from->toDateString(), $to->toDateString()])
            ->where('thema', 'LIKE', '%'.ProtocolSearch::PENDING_WORD.'%')
            ->orderBy('etos')->orderBy('protocolnum')->get()
            ->map(fn (Protocol $p) => Finding::about($p, 'Εκκρεμότητα στο θέμα.'))
            ->all();
    }
}
