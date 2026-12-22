<?php

namespace App\Services\Printing;

use App\Models\Protocol;
use App\Support\DateInput;
use App\Support\Mail\SummaryText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * R7: which protocols a printout or the Excel export covers: year, numbers from/to, protocol dates from/to.
 * The parameters keep the old print form's names (etosForMany, aponum, eosnum, apoProtocolDate, eosProtocolDate),
 * so old bookmarks and the old POST /printed still work.
 *
 * Invalid values are not guessed: they are left out and listed in $ignored, and the printout says so (B07).
 *
 * R7j (owner, 2026-12-22): chosen on the page for this print only, nowhere saved, in the printout's address:
 *  - max: how many protocols at most, from app.print_max_rows (PRINT_MAX_ROWS in .env, 5000), never above CEILINGS; the
 *    printout says when the range had more (before R7 it was cut silently);
 *  - perilipsi: how much of each Περίληψη a printout shows, 250 / 500 (default) characters or all; Excel has all of it.
 */
final class PrintRange
{
    public const NUMBERS = ['etosForMany' => 'Έτος', 'aponum' => 'Από αριθμό', 'eosnum' => 'Έως αριθμό'];

    public const DATES = ['apoProtocolDate' => 'Από ημ/νία', 'eosProtocolDate' => 'Έως ημ/νία'];

    /**
     * Most protocols of one request, by output. Measured (docs/reports/R7j.md) with 1,000-character summaries: these keep
     * PHP under about 200 of its 256 MB; 10,000 took 210–285 MB. A larger PRINT_MAX_ROWS, the operator's own choice, wins.
     */
    public const CEILINGS = ['book' => 8000, 'attachments' => 6000, 'xls' => 6000];

    /** perilipsi => its label; the number is characters */
    public const SUMMARIES = ['250' => 'έως 250 χαρακτήρες', '500' => 'έως 500 χαρακτήρες', 'all' => 'ολόκληρη'];

    public const SUMMARY = '500';

    public ?int $year = null;
    public ?int $from = null;
    public ?int $to = null;
    public ?Carbon $fromDate = null;
    public ?Carbon $toDate = null;
    public ?int $max = null;
    public string $summary = self::SUMMARY;

    /** @var list<string> labels and values (escaped) of what was left out */
    public array $ignored = [];

    public static function fromInput(array $input): self
    {
        $r = new self();
        foreach (self::NUMBERS as $field => $label) {
            $v = self::text($input, $field);
            if ($v === null) {
                $r->ignored[] = "$label «…»";
                continue;
            }
            if ($v === '') {
                continue;
            }
            if (! ctype_digit($v) || strlen($v) > 9) {
                $r->ignored[] = "$label «".e($v).'»';
                continue;
            }
            match ($field) { 'etosForMany' => $r->year = (int) $v, 'aponum' => $r->from = (int) $v, 'eosnum' => $r->to = (int) $v };
        }
        foreach (self::DATES as $field => $label) {
            $v = self::text($input, $field);
            if ($v === null) {
                $r->ignored[] = "$label «…»";
                continue;
            }
            if ($v === '') {
                continue;
            }
            $date = DateInput::expand($v);   // as the date fields: 9/4/25, 09042025 …
            if (! $date) {
                $r->ignored[] = "$label «".e($v).'»';
                continue;
            }
            $date = Carbon::createFromFormat(DateInput::FORMAT, $date)->startOfDay();
            $field === 'apoProtocolDate' ? $r->fromDate = $date : $r->toDate = $date;
        }

        $max = self::text($input, 'max');
        if ($max !== '') {
            $max !== null && ctype_digit($max) && strlen($max) <= 9 && (int) $max > 0 ? $r->max = (int) $max
                : $r->ignored[] = 'Έως πόσα πρωτόκολλα «'.e($max ?? '…').'»';
        }
        $summary = self::text($input, 'perilipsi');
        if ($summary !== '') {
            $summary !== null && isset(self::SUMMARIES[$summary]) ? $r->summary = $summary : $r->ignored[] = 'Περίληψη «'.e($summary ?? '…').'»';
        }

        return $r;
    }

    /** The trimmed text of a field; null for a list (aponum[]=…: Z33, a cast of it was a server error) */
    private static function text(array $input, string $field): ?string
    {
        $v = $input[$field] ?? '';

        return is_scalar($v) ? trim((string) $v) : null;
    }

    /** Nothing chosen: the old page went back without a word; the new page asks for a year or a range */
    public function isEmpty(): bool
    {
        return $this->year === null && $this->from === null && $this->to === null && $this->fromDate === null && $this->toDate === null;
    }

    public function query(): Builder
    {
        $q = Protocol::query();
        if ($this->year !== null) {
            $q->where('etos', $this->year);
        }
        if ($this->from !== null) {
            $q->where('protocolnum', '>=', $this->from);
        }
        if ($this->to !== null) {
            $q->where('protocolnum', '<=', $this->to);
        }
        if ($this->fromDate !== null) {
            $q->where('protocoldate', '>=', $this->fromDate->toDateString());
        }
        if ($this->toDate !== null) {
            $q->where('protocoldate', '<=', $this->toDate->toDateString());
        }

        return $q->orderBy('etos')->orderBy('protocolnum');
    }

    /** What the page offers: PRINT_MAX_ROWS */
    public static function defaultLimit(): int
    {
        return max(1, (int) config('app.print_max_rows', 5000));
    }

    /** @param 'book'|'attachments'|'xls' $output */
    public static function ceiling(string $output): int
    {
        return max(self::CEILINGS[$output], self::defaultLimit());
    }

    /**
     * How many protocols this print has at most
     *
     * @param 'book'|'attachments'|'xls' $output
     */
    public function limit(string $output): int
    {
        return min($this->max ?? self::defaultLimit(), self::ceiling($output));
    }

    /** A Περίληψη as long as chosen, «…» at the end of a longer one */
    public function summaryOf(?string $text): ?string
    {
        return $text === null || $this->summary === 'all' ? $text : SummaryText::cut($text, (int) $this->summary);
    }

    /** "έτους 2026", "έτους 2026, αριθμοί 10–20", "15/01/2026 – 31/01/2026" */
    public function describe(): string
    {
        $parts = [];
        if ($this->year !== null) {
            $parts[] = 'έτους '.$this->year;
        }
        if ($this->from !== null || $this->to !== null) {
            $parts[] = 'αριθμοί '.($this->from ?? 'αρχή').'–'.($this->to ?? 'τέλος');
        }
        if ($this->fromDate !== null || $this->toDate !== null) {
            $parts[] = 'ημερομηνίες '.($this->fromDate?->format('d/m/Y') ?? 'αρχή').' – '.($this->toDate?->format('d/m/Y') ?? 'σήμερα');
        }

        return implode(', ', $parts);
    }

    /** The parameters for a link to the printout */
    public function params(): array
    {
        return array_filter([
            'etosForMany' => $this->year, 'aponum' => $this->from, 'eosnum' => $this->to,
            'apoProtocolDate' => $this->fromDate?->format('d/m/Y'), 'eosProtocolDate' => $this->toDate?->format('d/m/Y'),
            'max' => $this->max === self::defaultLimit() ? null : $this->max, 'perilipsi' => $this->summary === self::SUMMARY ? null : $this->summary,
        ], fn ($v) => $v !== null);
    }
}
