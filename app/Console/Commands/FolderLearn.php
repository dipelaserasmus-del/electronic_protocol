<?php

namespace App\Console\Commands;

use App\Services\Folders\Suggestions\FolderSuggester;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * FS02: «Εκμάθηση» from the command line, as the button on the page «Προτεινόμενος φάκελος»: learns the folder
 * suggestion from the protocols of the last 360 days (default), of all years, or of a range, and replaces the stored
 * model. Prints only totals (no contents).
 */
class FolderLearn extends Command
{
    protected $signature = 'folders:learn
        {--days= : the last N days (default 360)}
        {--all : every year}
        {--from= : from this date (YYYY-MM-DD)}
        {--to= : up to this date (YYYY-MM-DD)}';

    protected $description = 'Folder suggestions: learn from the protocols (last 360 days, --all, or --from/--to) and store the model';

    public function handle(): int
    {
        foreach (['from', 'to'] as $o) {
            if ($this->option($o) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->option($o))) {
                $this->error("--$o: a date as YYYY-MM-DD");

                return self::FAILURE;
            }
        }
        [$from, $to] = match (true) {
            (bool) $this->option('all') => [null, null],
            $this->option('from') || $this->option('to') => [$this->option('from') ?: null, $this->option('to') ?: null],
            default => [CarbonImmutable::today()->subDays(max(1, (int) ($this->option('days') ?: FolderSuggester::DEFAULT_DAYS)))->format('Y-m-d'), null],
        };

        $info = FolderSuggester::learn($from, $to);
        $this->line(sprintf('Learned from %d protocols (%s to %s): %d folders, %d words, %d pairs, in %.2f s.',
            $info['protocols'], $from ?? 'the first', $to ?? 'today', $info['folders'], $info['words'], $info['pairs'], $info['seconds']));
        if (FolderSuggester::mode() !== 'learn') {
            $this->warn('Suggestions from learning are off: «Ρυθμίσεις → Προτεινόμενος φάκελος».');
        }

        return self::SUCCESS;
    }
}
