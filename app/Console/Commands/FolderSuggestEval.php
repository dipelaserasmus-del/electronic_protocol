<?php

namespace App\Console\Commands;

use App\Services\Folders\Suggestions\FolderModel;
use App\Services\Folders\Suggestions\TrainingSet;
use Illuminate\Console\Command;

/**
 * FS01: how well, and how fast, the folder suggestion would work on this database. It learns from the older protocols
 * and suggests a folder for each of the newest ones (--test percent, by date), then compares with the folder they got.
 * Prints only totals, percentages and timings: no subjects, names, addresses or folder codes (the owner runs it on the
 * real copy and sends the output).
 */
class FolderSuggestEval extends Command
{
    /** Bytes one (word, folder) row takes as a MySQL table, measured (utf8mb4, primary key on word + folder). */
    private const ROW_BYTES = 105;

    protected $signature = 'folders:suggest-eval
        {--test=25 : percent of the newest protocols to test on (the rest is learned from)}
        {--from= : only protocols from this date (YYYY-MM-DD)}
        {--to= : only protocols up to this date (YYYY-MM-DD)}
        {--page=15 : e-mails on one inbox page, for the time per page}';

    protected $description = 'Folder suggestions: accuracy and timings on this database (totals only, no contents)';

    public function handle(): int
    {
        $test = max(1, min(90, (int) $this->option('test')));
        $page = max(1, (int) $this->option('page'));
        foreach (['from', 'to'] as $o) {
            if ($this->option($o) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->option($o))) {
                $this->error("--$o: a date as YYYY-MM-DD");

                return self::FAILURE;
            }
        }

        $this->line('Folder suggestions: evaluation (FS01). Totals and timings only, no protocol contents.');
        $t = microtime(true);
        $set = TrainingSet::load($this->option('from') ?: null, $this->option('to') ?: null);
        $readTime = microtime(true) - $t;
        $n = count($set);
        if ($n < 20) {
            $this->warn("Too few protocols with a folder to evaluate ($n; at least 20).");

            return self::FAILURE;
        }
        $split = (int) floor($n * (100 - $test) / 100);
        [$learn, $check] = [array_slice($set, 0, $split), array_slice($set, $split)];

        $this->line(sprintf('Protocols with a folder: %s, %s to %s, %s folders. Reading them: %.2f s.',
            $this->num($n), $set[0]['date'], $set[$n - 1]['date'], $this->num(count(array_unique(array_column($set, 'folder')))), $readTime));
        $this->line(sprintf('Learned from the oldest %s (to %s); tested on the newest %s (%d%%).',
            $this->num(count($learn)), $learn[count($learn) - 1]['date'], $this->num(count($check)), $test));
        $this->line(sprintf('What the tested ones had: a sender address %d%%, attachment names %d%%.',
            $this->pct($check, fn ($r) => $this->has($r, 'a:')), $this->pct($check, fn ($r) => $this->has($r, 'f:'))));

        // the baseline: always the folder used most in what was learned
        $common = array_count_values(array_column($learn, 'folder'));
        arsort($common);
        $mostUsed = (string) array_key_first($common);
        $this->line(sprintf('Without learning (always the most used folder): right %d%%.',
            $this->pct($check, fn ($r) => $r['folder'] === $mostUsed)));

        $this->newLine();
        $this->line('Model                       right  words   pairs    table (est.)  learning  per suggestion  per page');
        $results = [];
        foreach (['all words' => [1, null], 'words seen twice or more' => [2, null], 'twice or more, top 5 folders' => [2, 5]] as $label => [$min, $top]) {
            $t = microtime(true);
            $model = new FolderModel;
            foreach ($learn as $r) {
                $model->learn($r['folder'], $r['features']);
            }
            $model->prune($min, $top);
            $learnTime = microtime(true) - $t;

            $t = microtime(true);
            $outcomes = [];
            foreach ($check as $r) {
                $s = $model->suggest($r['features']);
                // [confidence, right, a suggestion at all]: none when no word of it is known (Codex review on #195)
                $outcomes[] = [$s['confidence'] ?? 0.0, $s !== null && $s['folder'] === $r['folder'], $s !== null];
            }
            $each = (microtime(true) - $t) / count($check);
            $size = $model->size();
            $this->line(sprintf('%-27s %4d%%  %6s  %7s  %6.1f MB     %5.2f s   %7.3f ms      %5.1f ms',
                $label, $this->pct($outcomes, fn ($o) => $o[1]), $this->num($size['words']), $this->num($size['pairs']),
                $size['pairs'] * self::ROW_BYTES / 1e6, $learnTime, $each * 1000, $each * 1000 * $page));
            $results[$label] = $outcomes;
        }

        // the suggestion is shown only when the model is sure enough: how often, and how often it is then right
        $outcomes = $results['words seen twice or more'];   // FS02: the model that is stored (top 5 folders cost accuracy)
        $this->newLine();
        $this->line('Shown only above a confidence (words seen twice or more, the stored model):');
        $this->line('confidence  shown  right when shown');
        foreach ([0, 30, 50, 70, 80, 90, 95] as $c) {
            $isShown = fn ($o) => $o[2] && $o[0] * 100 >= $c;
            $shown = array_values(array_filter($outcomes, $isShown));
            $this->line(sprintf('   %3d%%      %3d%%     %s', $c, $this->pct($outcomes, $isShown),
                $shown === [] ? '–' : $this->pct($shown, fn ($o) => $o[1]).'%'));
        }
        $this->newLine();
        $this->line(sprintf('Peak memory: %d MB. PHP %s.', memory_get_peak_usage(true) / 1048576, PHP_VERSION));

        return self::SUCCESS;
    }

    private function has(array $row, string $prefix): bool
    {
        foreach ($row['features'] as $f) {
            if (str_starts_with($f, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function pct(array $rows, callable $test): int
    {
        return $rows === [] ? 0 : (int) round(100 * count(array_filter($rows, $test)) / count($rows));
    }

    private function num(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
