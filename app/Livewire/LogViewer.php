<?php

namespace App\Livewire;

use App\Services\Logs\LogReader;
use App\Support\Highlight;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * R6e: the application's log for administrators (Διαχείριση → Αρχεία καταγραφής), like a console: one row per entry
 * (time, coloured level, message), a click shows its details (the stack trace marked up); level filters, search with
 * the matches marked, a day at a time (‹ date ›, calendar) and pages within a day, refreshed every 10 s if asked.
 * Read by App\Services\Logs\LogReader (only the application's own files); everything shown is escaped.
 */
class LogViewer extends Component
{
    public const PER_PAGE = 100;

    #[Url]
    public string $day = '';

    /** @var list<string> levels shown ([] = all) */
    #[Url]
    public array $levels = [];

    #[Url]
    public string $q = '';

    #[Url]
    public int $page = 1;

    public bool $live = false;

    /** @var list<string> entries shown open */
    public array $open = [];

    public function boot(): void
    {
        abort_unless(Auth::user()?->role?->role === 'Διαχειριστής', 403);
    }

    public function mount(LogReader $reader): void
    {
        $days = $reader->days();
        if (! in_array($this->day, $days, true)) {
            $this->day = $days[0] ?? now()->format('Y-m-d');
        }
        $this->levels = array_values(array_intersect($this->levels, LogReader::LEVELS));
    }

    public function updated(string $name): void
    {
        // Z35 (P4, penetration test): «day» set from the browser is checked as on opening: anything that is not a date of
        // the calendar goes back to the newest day with entries (the view reads it as a date: a 500 before). A real date
        // without entries stays, as chosen in the calendar or by «Σήμερα».
        if ($name === 'day' && ! self::isDate($this->day)) {
            $this->day = app(LogReader::class)->days()[0] ?? now()->format('Y-m-d');
        }
        if (in_array($name, ['levels', 'q', 'day'], true) || str_starts_with($name, 'levels.')) {
            $this->page = 1;
            $this->open = [];
        }
    }

    /** Z35 (P4): a day of the calendar written Y-m-d, nothing else */
    public static function isDate(string $day): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** R6j (owner, 2026-11-25): today (an empty day says so) */
    public function today(): void
    {
        [$this->day, $this->page, $this->open] = [now()->format('Y-m-d'), 1, []];
    }

    /**
     * the previous (-1) / next (+1) day that has entries, from any day (review of R6j: also from a day without entries,
     * e.g. an empty today: ‹ goes to the newest day with entries)
     */
    public function step(int $by, LogReader $reader): void
    {
        $target = self::neighbour($reader->days(), $this->day, $by);
        if ($target !== null) {
            [$this->day, $this->page, $this->open] = [$target, 1, []];
        }
    }

    /** @param list<string> $days Y-m-d, newest first */
    public static function neighbour(array $days, string $day, int $by): ?string
    {
        $earlier = array_values(array_filter($days, fn ($d) => $d < $day));
        $later = array_values(array_filter($days, fn ($d) => $d > $day));
        return $by < 0 ? ($earlier[0] ?? null) : ($later ? end($later) : null);
    }

    public function toggle(string $id): void
    {
        $this->open = in_array($id, $this->open, true) ? array_values(array_diff($this->open, [$id])) : [...$this->open, $id];
    }

    public function gotoPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->open = [];
    }

    /** a stack trace / context: escaped, the search marked, "#n file(line): call" lines marked up */
    public static function details(string $text, string $q): string
    {
        $out = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^(#\d+) (.+?)\((\d+)\): (.*)$/', $line, $m)) {
                $out[] = '<span class="lt-n">' . e($m[1]) . '</span> <span class="lt-file">' . Highlight::html($m[2], $q) . '</span>(<span class="lt-line">'
                    . e($m[3]) . '</span>): <span class="lt-call">' . Highlight::html($m[4], $q) . '</span>';
            } elseif (preg_match('/^(#\d+) (.*)$/', $line, $m)) {
                $out[] = '<span class="lt-n">' . e($m[1]) . '</span> <span class="lt-call">' . Highlight::html($m[2], $q) . '</span>';
            } else {
                $out[] = Highlight::html($line, $q);
            }
        }
        return implode("\n", $out);
    }

    /** R6k: the export: personal data masked (on by default; off: the full text) */
    public bool $mask = true;

    /** the day's entries with the levels and the search applied (newest first) */
    private function filtered(array $all): array
    {
        $q = trim($this->q);
        $fold = fn (string $s) => \App\Support\TagList::fold($s);
        return array_values(array_filter($all, function ($e) use ($q, $fold) {
            if ($this->levels && ! in_array($e['level'], $this->levels, true)) {
                return false;
            }
            return $q === '' || str_contains($fold($e['message'] . "\n" . $e['details']), $fold($q));
        }));
    }

    /**
     * R6k (owner, 2026-11-25): «Εξαγωγή»: the day's entries as shown (levels, search; every page), oldest first, as a
     * text file in the log's own form; personal data masked unless the switch is off (App\Services\Logs\LogMask)
     */
    public function export(LogReader $reader)
    {
        $entries = array_reverse($this->filtered($reader->day($this->day)));   // administrators only: boot()
        $lines = [];
        foreach ($entries as $e) {
            $line = "[{$this->day} {$e['time']}] {$e['channel']}." . strtoupper($e['level']) . ": {$e['message']}" . ($e['details'] !== '' ? "\n{$e['details']}" : '');
            $lines[] = $this->mask ? \App\Services\Logs\LogMask::text($line) : $line;   // each entry on its own
        }
        $text = implode("\n", $lines) . ($lines ? "\n" : '');
        $name = 'log-' . $this->day . ($this->mask ? '' : '-full') . '.txt';
        return response()->streamDownload(fn () => print($text), $name, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function render(LogReader $reader)
    {
        $all = $reader->day($this->day);
        $counts = array_count_values(array_column($all, 'level'));
        $entries = $this->filtered($all);
        $pages = max(1, (int) ceil(count($entries) / self::PER_PAGE));
        $this->page = min(max(1, $this->page), $pages);
        $days = $reader->days();

        return view('livewire.log-viewer', [
            'entries' => array_slice($entries, ($this->page - 1) * self::PER_PAGE, self::PER_PAGE),
            'found' => count($entries),
            'total' => count($all),
            'counts' => $counts,
            'pages' => $pages,
            'days' => $days,
            'truncated' => $reader->truncated,
            'files' => $reader->files(),
            'allLevels' => LogReader::LEVELS,
        ]);
    }
}
