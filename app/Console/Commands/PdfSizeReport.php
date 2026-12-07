<?php

namespace App\Console\Commands;

use App\Services\Attachments\PdfSizeAnalysis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * PC01 (owner, 2026-12-07): would compressing the stored PDFs be worth it? Reads every PDF attachment (not those in
 * the trash), counts the ones that must be left alone (signed, encrypted, forms, …), and estimates what the others
 * would weigh with their scanned pictures at --dpi and JPEG --quality: a random --sample of the files is encoded again
 * for real (GD, in memory), the rest projected from it by kind of picture and resolution. Changes nothing, writes
 * nothing, needs no new software. Prints only totals: no names, numbers, subjects or paths (the owner runs it on the
 * real copy and may send the output, as with folders:suggest-eval).
 */
class PdfSizeReport extends Command
{
    /** an attachment inside a stored .eml is base64 with line breaks: 4/3 × 78/76 */
    private const BASE64 = 1.368;

    private const MB = 1048576;

    protected $signature = 'attachments:pdf-report
        {--dpi=200 : resolution grey and colour pictures would be brought down to (100–600)}
        {--quality=80 : JPEG quality they would be saved at (30–95)}
        {--sample=300 : how many PDFs to try for real (a number, or "all"); the rest are projected}
        {--min-percent=25 : a file counts as worth compressing when it would shrink by at least this percent…}
        {--min-mb=1 : …and by at least this many MB}
        {--seed=1 : the random choice of the sample (the same seed, the same files)}';

    protected $description = 'PDF attachments: how many could be compressed and how much space it would save (reads only, totals only)';

    public function handle(): int
    {
        $dpi = (int) $this->option('dpi');
        $quality = (int) $this->option('quality');
        $sampleOpt = (string) $this->option('sample');
        if ($dpi < 100 || $dpi > 600 || $quality < 30 || $quality > 95 || ! preg_match('/^(all|\d+)$/', $sampleOpt)) {
            $this->error('--dpi 100–600, --quality 30–95, --sample a number or "all".');

            return self::FAILURE;
        }
        $minPercent = max(0.0, (float) $this->option('min-percent'));
        $minBytes = max(0.0, (float) $this->option('min-mb')) * self::MB;
        ini_set('memory_limit', '2048M');   // a 64 MB file and an 80-megapixel picture in GD at once (PdfSizeAnalysis::MAX_PIXELS)
        $started = microtime(true);

        $this->line('PDF compression: what it could save (PC01). Reads the files only; changes nothing.');
        $this->line('Totals only (no names, numbers, subjects or paths): you may send this output to Claude.');
        $this->line(sprintf('Settings: grey / colour pictures at %d dpi, JPEG quality %d; black-and-white at %d dpi.', $dpi, $quality, PdfSizeAnalysis::BILEVEL_DPI));

        $base = DB::table('attachments')->whereNull('deleted_at')->whereNotNull('savedPath')->where('savedPath', '!=', '');
        $allFiles = (clone $base)->count();
        $allBytes = (int) (clone $base)->sum('size');
        // the e-mails kept with protocols: every .eml (the inbox names its copy email_…; an .eml dropped on Νέο keeps its
        // own name, Codex review on #303) and the inbox's .html copies
        $mails = (clone $base)->where(fn ($q) => $q->where('name', 'like', '%.eml')->orWhere('name', 'like', 'email\_%.html'));
        $mailFiles = (clone $mails)->count();
        $mailBytes = (int) (clone $mails)->sum('size');
        // only a stored .eml keeps the attachments' bytes; the .html copy (saveEmailAs empty) is the message's text only
        // (Codex review on #303)
        $withMail = array_flip((clone $base)->where('name', 'like', '%.eml')->pluck('protocol_id')->all());

        $pdfs = (clone $base)
            ->leftJoin('protocols', 'protocols.id', '=', 'attachments.protocol_id')
            ->where(fn ($q) => $q->where('attachments.name', 'like', '%.pdf')->orWhere('attachments.mimeType', 'application/pdf'))
            ->orderBy('attachments.id')
            ->get(['attachments.id', 'attachments.protocol_id', 'attachments.savedPath', 'protocols.etos']);
        $n = $pdfs->count();
        if ($n === 0) {
            $this->warn('No PDF attachments.');

            return self::SUCCESS;
        }
        $ids = $pdfs->pluck('id')->all();
        mt_srand((int) $this->option('seed'));
        shuffle($ids);
        $sample = array_flip($sampleOpt === 'all' ? $ids : array_slice($ids, 0, (int) $sampleOpt));
        mt_srand();

        $analysis = new PdfSizeAnalysis($dpi, $quality);
        $disk = Storage::disk();
        $files = [];        // each readable, not skipped PDF: [size, year, in e-mail, pages, known saving, [bucket => bytes] to project]
        $skipped = array_fill_keys(array_merge(['missing'], PdfSizeAnalysis::SKIP_REASONS), [0, 0]);
        $tried = [];        // bucket => [before, after]
        $kinds = [];        // kind => [pictures, bytes]
        $totalBytes = 0;
        $sampled = 0;
        $loose = 0;
        $bar = $this->output->createProgressBar($n);
        foreach ($pdfs as $row) {
            $bar->advance();
            $path = (string) $row->savedPath;
            if (! $disk->exists($path) || ! is_file($disk->path($path))) {
                $skipped['missing'][0]++;
                continue;
            }
            $data = (string) file_get_contents($disk->path($path));
            $size = strlen($data);
            $totalBytes += $size;
            $try = isset($sample[$row->id]);
            try {
                $r = $analysis->analyse($data, $try);
            } catch (\Throwable) {
                $r = ['skip' => 'unreadable'];   // one odd file never stops the report (Codex review on #303)
            }
            unset($data);
            if ($r['skip'] !== null) {
                $skipped[$r['skip']][0]++;
                $skipped[$r['skip']][1] += $size;
                continue;
            }
            $sampled += $try ? 1 : 0;
            $loose += $r['loose'] ? 1 : 0;
            $known = 0;
            $project = [];
            foreach ($r['images'] as $img) {
                $kinds[$img['kind']][0] = ($kinds[$img['kind']][0] ?? 0) + 1;
                $kinds[$img['kind']][1] = ($kinds[$img['kind']][1] ?? 0) + $img['bytes'];
                if ($img['estimate'] === null) {
                    $project[$img['bucket']] = ($project[$img['bucket']] ?? 0) + $img['bytes'];
                    continue;
                }
                $known += $img['bytes'] - $img['estimate'];
                if ($try && in_array($img['kind'], ['grey-jpeg', 'colour-jpeg', 'grey-raw', 'colour-raw'], true)) {
                    $tried[$img['bucket']][0] = ($tried[$img['bucket']][0] ?? 0) + $img['bytes'];
                    $tried[$img['bucket']][1] = ($tried[$img['bucket']][1] ?? 0) + $img['estimate'];
                }
            }
            $files[] = [$size, (int) $row->etos, isset($withMail[$row->protocol_id]), $r['pages'], $known, $project, $r['imageBytes']];
        }
        $bar->finish();
        $this->newLine(2);

        // the projection: the share each band of tried pictures kept
        $ratio = [];
        foreach ($tried as $bucket => [$before, $after]) {
            $ratio[$bucket] = $before > 0 ? $after / $before : 1.0;
        }
        $notProjected = 0;
        $worth = ['files' => 0, 'size' => 0, 'saving' => 0, 'mailSaving' => 0];
        $all = ['size' => 0, 'saving' => 0];
        $years = [];
        $perPage = array_fill_keys(['up to 100 KB', '100–300 KB', '300 KB–1 MB', 'over 1 MB'], [0, 0]);
        $sizes = array_fill_keys(['up to 1 MB', '1–5 MB', '5–20 MB', 'over 20 MB'], [0, 0]);
        $scanned = 0;
        $inMail = [0, 0];
        foreach ($files as [$size, $year, $mail, $pages, $known, $project, $imageBytes]) {
            $saving = $known;
            foreach ($project as $bucket => $bytes) {
                if (isset($ratio[$bucket])) {
                    $saving += (int) round($bytes * (1 - $ratio[$bucket]));
                } else {
                    $notProjected += $bytes;
                }
            }
            $saving = max(0, min($size, $saving));
            $all['size'] += $size;
            $all['saving'] += $saving;
            $scanned += $imageBytes >= $size / 2 ? 1 : 0;
            if ($mail) {
                $inMail[0]++;
                $inMail[1] += $size;
            }
            $y = $years[$year] ?? ['files' => 0, 'size' => 0, 'worth' => 0, 'saving' => 0];
            $y['files']++;
            $y['size'] += $size;
            if ($saving >= $minBytes && $saving * 100 >= $minPercent * $size) {
                $worth['files']++;
                $worth['size'] += $size;
                $worth['saving'] += $saving;
                $worth['mailSaving'] += $mail ? $saving : 0;
                $y['worth']++;
                $y['saving'] += $saving;
            }
            $years[$year] = $y;
            $kbPage = $pages > 0 ? $size / $pages / 1024 : 0;
            $band = $kbPage <= 100 ? 'up to 100 KB' : ($kbPage <= 300 ? '100–300 KB' : ($kbPage <= 1024 ? '300 KB–1 MB' : 'over 1 MB'));
            $perPage[$band][0]++;
            $perPage[$band][1] += $size;
            $mb = $size / self::MB;
            $band = $mb <= 1 ? 'up to 1 MB' : ($mb <= 5 ? '1–5 MB' : ($mb <= 20 ? '5–20 MB' : 'over 20 MB'));
            $sizes[$band][0]++;
            $sizes[$band][1] += $size;
        }

        // 1. where the space is
        $this->info('1. The stored files (not in the trash)');
        $this->table(['', 'files', 'size'], [
            ['all attachments', $this->num($allFiles), $this->mb($allBytes)],
            ['PDF', $this->num($n), $this->mb($totalBytes) . ' (' . $this->pct($totalBytes, $allBytes) . ')'],
            ['stored e-mails (.eml / .html)', $this->num($mailFiles), $this->mb($mailBytes) . ' (' . $this->pct($mailBytes, $allBytes) . ')'],
        ]);

        // 2. which PDFs may be touched
        $this->info('2. PDFs left as they are');
        $labels = [
            'missing' => 'file not found on disk', 'signed' => 'digitally signed or timestamped', 'encrypted' => 'encrypted',
            'form' => 'form with fields', 'embedded' => 'files embedded in the PDF', 'pdfa' => 'PDF/A (archival format)',
            'unreadable' => 'not understood by the analysis',
        ];
        $rows = [];
        foreach ($skipped as $reason => [$count, $bytes]) {
            $rows[] = [$labels[$reason], $this->num($count), $reason === 'missing' ? '—' : $this->mb($bytes)];
        }
        $rows[] = ['could be compressed', $this->num(count($files)), $this->mb($all['size'])];
        $this->table(['', 'PDFs', 'size'], $rows);
        if ($loose > 0) {
            $this->line(sprintf('Of those that could be compressed, %s were read by the looser pass (a damaged index inside the file; their pictures all measured against the first page size).', $this->num($loose)));
        }

        // 3. what they are like
        $this->info('3. The PDFs that could be compressed');
        $this->line(sprintf('Mostly pictures (scans): %s of %s. Registered from an e-mail kept as .eml (it holds them again): %s, %s.',
            $this->num($scanned), $this->num(count($files)), $this->num($inMail[0]), $this->mb($inMail[1])));
        $this->table(['size per page', 'PDFs', 'size'], array_map(fn ($k, $v) => [$k, $this->num($v[0]), $this->mb($v[1])], array_keys($perPage), $perPage));
        $this->table(['file size', 'PDFs', 'size'], array_map(fn ($k, $v) => [$k, $this->num($v[0]), $this->mb($v[1])], array_keys($sizes), $sizes));
        $kindLabels = ['grey-jpeg' => 'grey, JPEG', 'colour-jpeg' => 'colour, JPEG', 'grey-raw' => 'grey, unpacked', 'colour-raw' => 'colour, unpacked', 'bilevel' => 'black-and-white', 'other' => 'other kinds (left as they are)'];
        $this->table(['pictures', 'count', 'size'], array_map(fn ($k) => [$kindLabels[$k], $this->num($kinds[$k][0] ?? 0), $this->mb($kinds[$k][1] ?? 0)], array_keys($kindLabels)));

        // 4. the estimate
        $this->info('4. Estimated saving');
        $this->line(sprintf('Tried for real: the pictures of %s PDFs (sample); the others projected from them by kind and resolution.', $this->num($sampled)));
        $bands = [];
        foreach ($tried as $bucket => [$before, $after]) {
            [$kind, $band] = explode('|', $bucket);
            $bands[] = [$kindLabels[$kind], $band, $this->mb($before), $this->mb($after), $this->pct($before - $after, $before)];
        }
        usort($bands, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        if ($bands) {
            $this->table(['tried pictures', 'resolution', 'before', 'after', 'saved'], $bands);
        }
        if ($notProjected > 0) {
            $this->line(sprintf('Pictures of a kind and resolution the sample did not have, counted as unchanged: %s.', $this->mb($notProjected)));
        }
        $this->table(['', 'PDFs', 'size now', 'saved', 'after'], [
            [sprintf('worth it (≥ %s%% and ≥ %s MB)', $this->option('min-percent'), $this->option('min-mb')), $this->num($worth['files']), $this->mb($worth['size']), $this->mb($worth['saving']), $this->mb($worth['size'] - $worth['saving'])],
            ['every PDF that could be compressed', $this->num(count($files)), $this->mb($all['size']), $this->mb($all['saving']), $this->mb($all['size'] - $all['saving'])],
        ]);
        $this->line(sprintf('Of the «worth it» saving, %s is in PDFs registered from an e-mail: their stored .eml keeps about %s of them as they are unless it is changed too.',
            $this->mb($worth['mailSaving']), $this->mb((int) round($worth['mailSaving'] * self::BASE64))));

        // 5. per year
        ksort($years);
        $this->info('5. By protocol year');
        $this->table(['year', 'PDFs', 'size', 'worth it', 'saved'], array_map(fn ($year, $y) => [
            $year ?: '—', $this->num($y['files']), $this->mb($y['size']), $this->num($y['worth']), $this->mb($y['saving']),
        ], array_keys($years), $years));

        $this->line(sprintf('An estimate: real tools (e.g. Ghostscript) may do somewhat better (black-and-white packing, fonts, structure) or keep more. Time: %.0f s.', microtime(true) - $started));

        return self::SUCCESS;
    }

    private function num(int|float $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    private function mb(int|float $bytes): string
    {
        return $bytes >= 1024 * self::MB ? number_format($bytes / 1024 / self::MB, 2, ',', '.') . ' GB' : number_format($bytes / self::MB, 1, ',', '.') . ' MB';
    }

    private function pct(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? number_format(100 * $part / $whole, 0) . '%' : '—';
    }
}
