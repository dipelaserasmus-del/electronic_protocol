<?php

namespace App\Services\Backups;

use App\Models\FullBackup;
use App\Support\AppVersion;
use App\Exceptions\TwoLanguageException;
use RuntimeException;

/**
 * P05 (owner, 2026-12-05): a full backup written out as an ordinary folder, for looking things up or handing over:
 *
 *   <target>/<backup name>/
 *     database.sql.gz   the database (loads into any MySQL / MariaDB 10.5+)
 *     files/<path>      every file of the backup under its real path and name in storage/app (attachments, trash, stamp, logo)
 *     manifest.json     the backup's own list (every file's SHA-256)
 *     README.txt        what it is and how to use it
 *
 * Every file is copied from the shared store while its SHA-256 is computed and compared with the manifest; one that
 * differs stops the export and nothing is left (written as «.<name>.partial», renamed when complete). Held under the
 * full backups' lock, so no backup is written and the store is not cleaned meanwhile. Nothing in the application
 * changes. `./ops.sh export-full <name> <folder>` runs it in a container that sees that folder as /export.
 * P06: also the page's «Εξαγωγή σε φακέλους» (FullExports, by the scheduler, into <backups folder>/exports), through
 * exportLocked() with a cancel callback.
 */
final class FullBackupExport
{
    public function __construct(private FullBackups $backups) {}

    /** A path from a manifest that stays inside the export folder */
    public static function safePath(string $path): bool
    {
        return $path !== '' && ! str_starts_with($path, '/') && ! str_contains($path, "\0")
            && ! in_array('..', explode('/', $path), true) && ! in_array('.', explode('/', $path), true);
    }

    /**
     * @param  callable(string, string): void|null  $say  progress lines: Greek (the page), English (the terminal; P17)
     * @return array{folder: string, files: int, bytes: int}
     */
    public function export(FullBackup $backup, string $target, ?callable $say = null): array
    {
        [$target, $out] = $this->prepare($backup, $target);

        $done = $this->backups->exclusively(fn () => $this->write($backup, $target, $out, $say ?? fn () => null, fn () => null));
        if ($done === null) {
            throw new TwoLanguageException('Γίνεται ένα αντίγραφο, ένας έλεγχος ή μια επαναφορά· δοκιμάστε ξανά όταν τελειώσει.',
                'A backup, a check or a restore is under way: try again when it is done.');
        }

        return $done;
    }

    /**
     * P06: the same, for a caller that already holds the full backups' lock (FullExports::work(), the page's «Εξαγωγή σε
     * φακέλους»: the cache lock is not re-entrant). $stop is called before the database and before each file; it throws
     * Cancelled to stop, and nothing is left (the partial folder is removed).
     *
     * @param  callable(string): void|null  $say  progress lines
     * @param  callable(): void|null  $stop
     * @return array{folder: string, files: int, bytes: int, renamed: array<string, string>}
     */
    public function exportLocked(FullBackup $backup, string $target, ?callable $say = null, ?callable $stop = null): array
    {
        [$target, $out] = $this->prepare($backup, $target);

        return $this->write($backup, $target, $out, $say ?? fn () => null, $stop ?? fn () => null);
    }

    /** @return array{0: string, 1: string} the target folder and the export's folder in it */
    private function prepare(FullBackup $backup, string $target): array
    {
        $target = rtrim($target, '/');
        if (! is_dir($target)) {
            throw new TwoLanguageException("Ο φάκελος $target δεν υπάρχει.", "The folder $target does not exist.");
        }
        if (! is_writable($target)) {
            throw new TwoLanguageException("Ο φάκελος $target δεν επιτρέπει εγγραφή.", "The folder $target cannot be written to.");
        }
        $out = $target.'/'.$backup->name;
        if (file_exists($out)) {
            throw new TwoLanguageException("Ο φάκελος $out υπάρχει ήδη: διαλέξτε άλλον ή διαγράψτε τον.",
                "The folder $out exists already: choose another or delete it.");
        }

        return [$target, $out];
    }

    /** @return array{folder: string, files: int, bytes: int, renamed: array<string, string>} */
    private function write(FullBackup $backup, string $target, string $out, callable $say, callable $stop): array
    {
        $folder = (string) $backup->folder();
        $manifest = FullBackups::manifestOf($backup);   // Z33: the one the application wrote, or refused
        if ($manifest === null) {
            throw new RuntimeException(FullBackups::manifestProblemOf($backup));   // R6u: or its key is not in .env
        }
        $store = FileStore::for((string) $backup->directory, $manifest);
        // AR01c: the files of removed years are not in the store any more (they are in ΑΡΙΑΔΝΗ's packages)
        $manifest = \App\Services\Archive\DetachedYears::filterManifest($manifest);
        $partial = $target.'/.'.$backup->name.'.partial';
        if (file_exists($partial)) {
            $this->remove($partial, $target);   // left by an export cut off
        }
        if (! @mkdir($partial.'/files', 0775, true)) {
            throw new TwoLanguageException("Δεν δημιουργείται ο φάκελος $partial.", "The folder $partial cannot be created.");
        }
        try {
            $stop();
            $say('Βάση δεδομένων…', 'Database…');   // P17: the page shows the first, the terminal the second
            // R6u: an encrypted backup is written out decrypted (that is what the export is for)
            $this->copyChecked(Sealed::readable($folder.'/'.$manifest['database']['file']), $partial.'/'.FullBackups::DATABASE,
                (string) $manifest['database']['sha256'], 'η βάση δεδομένων ('.$manifest['database']['file'].')',
                'the database ('.$manifest['database']['file'].')');
            if (isset($manifest['encryption']) || isset($manifest['released'])) {
                // R6u: written decrypted; AR01c: the list as exported, without the removed years' files («released» names them)
                $plain = $manifest;
                unset($plain['encryption']);
                $plain['database']['file'] = FullBackups::DATABASE;
                $json = json_encode($plain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                if (@file_put_contents($partial.'/'.FullBackups::MANIFEST, $json) !== strlen($json)) {
                    throw new TwoLanguageException('Δεν γράφτηκε το manifest.json (γεμάτος δίσκος;).', 'manifest.json was not written (disk full?).');
                }
            } elseif (! @copy($folder.'/'.FullBackups::MANIFEST, $partial.'/'.FullBackups::MANIFEST)) {
                throw new TwoLanguageException('Δεν αντιγράφηκε το manifest.json.', 'manifest.json was not copied.');
            }

            $bytes = 0;
            $renamed = [];
            $total = count($manifest['files']);
            foreach ($manifest['files'] as $i => $f) {
                $stop();   // P06: «Ακύρωση» on the page, between files
                if (! self::safePath((string) $f['path'])) {
                    throw new TwoLanguageException('Μη αποδεκτή διαδρομή στο manifest: '.$f['path'], 'A path the manifest may not hold: '.$f['path']);
                }
                $dest = $partial.'/files/'.$f['path'];
                if (! is_dir(dirname($dest)) && ! @mkdir(dirname($dest), 0775, true) && ! is_dir(dirname($dest))) {
                    throw new TwoLanguageException('Δεν δημιουργείται ο φάκελος για '.$f['path'].'.', 'The folder for '.$f['path'].' cannot be created.');
                }
                // review of P05: on a Windows drive «Report.pdf» and «report.pdf» are one name; a file is only ever
                // created new, and one whose name is taken is written as «report (2).pdf», listed in the README
                $dest = $this->copyChecked($store->source((string) $f['sha256']), $dest, (string) $f['sha256'], $f['path']);
                if ($dest !== $partial.'/files/'.$f['path']) {
                    $renamed[$f['path']] = substr($dest, strlen($partial.'/files/'));
                }
                if (isset($f['mtime'])) {
                    @touch($dest, (int) $f['mtime']);
                }
                $bytes += (int) $f['size'];
                if (($i + 1) % 500 === 0) {
                    $say('Αρχεία: '.($i + 1).' από '.$total.'…', 'Files: '.($i + 1).' of '.$total.'…');
                }
            }
            if ($renamed !== []) {
                $say(count($renamed).' αρχεία γράφτηκαν με άλλο όνομα (το ίδιο όνομα με άλλα κεφαλαία· δείτε το README.txt).',
                    count($renamed).' file(s) written under another name (the same name in other capitals; see README.txt).');
            }
            file_put_contents($partial.'/README.txt', $this->readme($backup, $manifest, $bytes, $renamed));
            $stop();
            if (! @rename($partial, $out)) {
                throw new TwoLanguageException("Δεν ολοκληρώθηκε η εγγραφή του $out.", "$out was not finished.");
            }
        } catch (\Throwable $e) {
            $this->remove($partial, $target);
            throw $e;
        }

        return ['folder' => $out, 'files' => $total, 'bytes' => $bytes, 'renamed' => $renamed];
    }

    /**
     * Copies while hashing into a file created new (never over another: «x»); a copy whose SHA-256 is not the
     * manifest's is an error. Returns where it was written: $to, or «name (2).ext» … when that name is taken.
     */
    private function copyChecked(string $from, string $to, string $sha256, string $what, ?string $whatEn = null): string
    {
        $whatEn ??= $what;
        $in = @fopen($from, 'rb');
        if ($in === false) {
            throw new TwoLanguageException('Λείπει από το αντίγραφο: '.$what.'.', 'Missing from the backup: '.$whatEn.'.');
        }
        $info = pathinfo($to);
        $ext = isset($info['extension']) ? '.'.$info['extension'] : '';
        $outFile = false;
        for ($n = 1; $n <= 100 && $outFile === false; $n++) {
            $candidate = $n === 1 ? $to : $info['dirname'].'/'.$info['filename'].' ('.$n.')'.$ext;
            $outFile = @fopen($candidate, 'xb');
        }
        if ($outFile === false) {
            fclose($in);
            throw new TwoLanguageException('Δεν γράφεται: '.$to.'.', 'Cannot be written: '.$to.'.');
        }
        $to = $candidate;
        $ctx = hash_init('sha256');
        try {
            while (! feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === false) {
                    throw new TwoLanguageException('Δεν διαβάζεται: '.$what.'.', 'Cannot be read: '.$whatEn.'.');
                }
                hash_update($ctx, $chunk);
                if (fwrite($outFile, $chunk) !== strlen($chunk)) {
                    throw new TwoLanguageException('Δεν γράφτηκε ολόκληρο (γεμάτος δίσκος;): '.$what.'.', 'Not written whole (disk full?): '.$whatEn.'.');
                }
            }
        } finally {
            fclose($in);
            fclose($outFile);
        }
        if (hash_final($ctx) !== $sha256) {
            throw new TwoLanguageException('Έχει αλλοιωθεί στο αντίγραφο: '.$what.'. Κάντε Έλεγχο του αντιγράφου στη σελίδα.',
                'Damaged in the backup: '.$whatEn.'. Check the backup on the backups page (Έλεγχος).');
        }

        return $to;
    }

    /** @param  array<string, string>  $renamed  manifest path => the path written */
    private function readme(FullBackup $backup, array $manifest, int $bytes, array $renamed = []): string
    {
        $counts = $manifest['counts'] ?? [];
        $names = $renamed === [] ? [] : array_merge(['',
            'Written under another name (on this disk the name was taken by a file that differs only in capitals):'],
            array_map(fn ($from, $to) => '  files/'.$to.'   is   '.$from, array_keys($renamed), $renamed));

        return implode("\n", array_merge([
            'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: full backup '.$backup->name.', written out as an ordinary folder',
            'Made: '.($manifest['created_at'] ?? $backup->finished_at?->toIso8601String() ?? '?')
                .' · exported: '.now()->toIso8601String(),
            'Application version of the backup: '.($manifest['app_commit'] ?? 'unknown').' (last migration '.($manifest['last_migration'] ?? '?').')'
                .' · this export: '.(AppVersion::commit() ?? 'unknown'),
            'Protocols: '.($counts['protocols'] ?? '?').' · attachments: '.($counts['attachments'] ?? '?')
                .' · files: '.count($manifest['files']).' ('.\App\Support\FileBadge::size($bytes).')',
            '',
            'database.sql.gz  the whole database (mysqldump). To look things up, load it into a separate database, e.g.',
            '                 gunzip -c database.sql.gz | mysql -u root -p --default-character-set=utf8mb4 lookup',
            'files/           every file under its path in storage/app: files/arxeio/<folder>/... are the attachments,',
            '                 files/trash/... the trash, files/stamp/... the stamp, files/brand/... the logo',
            'manifest.json    the backup\'s list: every file\'s path, SHA-256 (sha256sum), size and protocol year',
            '',
            'Not included: the .env file (passwords, APP_KEY); `./ops.sh backup` holds it.',
            ...(isset($manifest['encryption']) ? ['The backup is encrypted (key '.BackupKey::display((string) $manifest['encryption']['key'])
                .'); this export is not: every file here is readable as it is.'] : []),
            ...(isset($manifest['released']) ? ['Without the files of the years detached to the archive ΑΡΙΑΔΝΗ (in its year packages): '
                .implode(', ', array_map(fn ($y, $n) => $y.' ('.$n.' files)', array_keys($manifest['released']), $manifest['released']))
                .'. The database still holds their rows; a restore removes them again.'] : []),
            'This folder holds the protocols and their attachments: keep it private.',
            'To put this backup back into the application use the backups page (Επαναφορά) or ./ops.sh restore-full,',
            'not this folder.',
        ], $names, ['']));
    }

    /** Z33 (C26): never through a link (a «.<name>.partial» planted as a link to storage/app would have emptied it) */
    private function remove(string $dir, string $target): void
    {
        FullBackups::removeInside($dir, $target);
    }
}
