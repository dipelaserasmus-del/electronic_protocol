<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use App\Services\Stamp\Pdf\OldStampRemover;
use App\Services\Stamp\StampedCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * R4g: the files saved before R4f (attachments.stamp_in_file) and their old stamp.
 *
 *   php artisan stamp:old            what there is (counts only; --list: one line per file)
 *   php artisan stamp:old --apply    PDFs: the old tool's stamp taken out (the file as stamped is kept in
 *                                    storage/app/stamp-originals/, same path); PDFs the old tool never wrote get
 *                                    the new stamp when shown. Both then follow «Με σφραγίδα» (R4f).
 * Word files (docx, odt) stay as they are: the old tool saved them again, the file before it is not there to restore.
 *
 *   php artisan stamp:old --none-stamped
 *                                    R4m (owner, 2026-11-26): the old server never stamped (its setting putStamp was
 *                                    off), so no file carries a stamp: every mark is taken away (PDF, Word, unreadable
 *                                    or missing alike) and they all follow «Με σφραγίδα». No file is read or changed.
 */
class OldStamps extends Command
{
    protected $signature = 'stamp:old {--apply : take the old stamp out of the PDFs (originals kept)} {--list : one line per file}
        {--none-stamped : the old server never stamped: no file is marked as stamped any more (files untouched)}';

    protected $description = 'Files saved with the old stamp: what there is, and (--apply) take it out of the PDFs';

    public const ORIGINALS = 'stamp-originals';

    public function handle(OldStampRemover $remover): int
    {
        if ($this->option('none-stamped')) {
            return $this->noneStamped();
        }
        $apply = (bool) $this->option('apply');
        $counts = ['removable' => 0, 'no-old-stamp' => 0, 'unknown' => 0, 'word' => 0, 'missing' => 0, 'done' => 0, 'cleared' => 0];
        \App\Services\Archive\DetachedYears::excludeAttachments(Attachment::query(), frozen: true)->where('stamp_in_file', true)->orderBy('id')->chunkById(200,   // AR01c: a frozen year's files stay as its package has them
             function ($chunk) use ($remover, $apply, &$counts) {
            foreach ($chunk as $a) {
                $path = $a->storedFilePath();
                $ext = strtolower(pathinfo((string) ($path ?? $a->name), PATHINFO_EXTENSION));
                if ($ext !== 'pdf') {
                    $counts['word']++;
                    $this->listLine($a, 'Word: stays as it is');
                    continue;
                }
                if ($path === null) {
                    $counts['missing']++;
                    continue;
                }
                $pdf = Storage::get($path);
                $found = $remover->analyse($pdf);
                if ($found['stamped']) {
                    $counts['removable']++;
                    $this->listLine($a, 'the old stamp is taken out (' . $found['pages'] . ' page(s))');
                    if ($apply && $this->unstamp($a, $path, $pdf, $remover)) {
                        $counts['done']++;
                    }
                } elseif ($found['reason'] === OldStampRemover::NOT_OLD_TOOL) {
                    $counts['no-old-stamp']++;   // never went through the old tool: no stamp inside
                    $this->listLine($a, 'no old stamp');
                    if ($apply) {
                        $a->stamp_in_file = false;
                        $a->saveQuietly();
                        $counts['cleared']++;
                    }
                } else {
                    $counts['unknown']++;
                    $this->listLine($a, 'stays as it is: ' . $found['reason']);
                }
            }
        });

        $this->info('Files with the old stamp (saved before R4f):');
        $this->line("  PDFs whose old stamp is taken out: {$counts['removable']}" . ($apply ? " (taken out: {$counts['done']})" : ''));
        $this->line("  PDFs without the old stamp: {$counts['no-old-stamp']}" . ($apply ? " (they get the new stamp when opened: {$counts['cleared']})" : ''));
        $this->line("  PDFs that stay as they are (encrypted, another form): {$counts['unknown']}");
        $this->line("  Word (docx, odt), staying as they are: {$counts['word']}");
        $this->line("  Without a file on the disk: {$counts['missing']}");
        if (! $apply && $counts['removable'] + $counts['no-old-stamp'] > 0) {
            $this->line('To do it: php artisan stamp:old --apply (the files as they are now are kept in storage/app/' . self::ORIGINALS . ').');
        }
        return self::SUCCESS;
    }

    /** R4m: every «stamp inside the file» mark taken away; the files themselves are not read or changed */
    private function noneStamped(): int
    {
        // review of R4m: also the attachments in the trash, so one restored later follows «Με σφραγίδα» too
        $cleared = \App\Services\Archive\DetachedYears::excludeAttachments(Attachment::withTrashed(), frozen: true)->where('stamp_in_file', true)->update(['stamp_in_file' => false]);   // AR01c
        $this->info("The old application did not stamp: {$cleared} file(s) no longer marked as stamped.");
        $this->line('They all follow «Με σφραγίδα» like the new ones. No file was changed.');
        return self::SUCCESS;
    }

    private function unstamp(Attachment $a, string $path, string $pdf, OldStampRemover $remover): bool
    {
        try {
            $clean = $remover->remove($pdf);
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
        $keep = self::ORIGINALS . '/' . $path;
        // the file as it was, before this command: kept first, or nothing is changed (review of R4g); a disk may
        // answer false or throw
        $write = function (string $to, string $bytes): bool {
            try {
                return Storage::put($to, $bytes) && Storage::get($to) === $bytes;
            } catch (\Throwable $e) {
                report($e);
                return false;
            }
        };
        if (! Storage::exists($keep) && ! $write($keep, $pdf)) {
            $this->warn("#{$a->id}: no copy could be kept; the file stays as it is.");
            return false;
        }
        if (! $write($path, $clean)) {
            $this->warn("#{$a->id}: not written; the file stays as it is.");
            return false;
        }
        $a->stamp_in_file = false;
        $a->save();   // size and SHA-256 of the file now stored
        StampedCopy::forget($a);
        return true;
    }

    private function listLine(Attachment $a, string $what): void
    {
        if ($this->option('list')) {
            $this->line("#{$a->id}  {$what}");
        }
    }
}
