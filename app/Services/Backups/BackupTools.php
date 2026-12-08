<?php

namespace App\Services\Backups;

use App\Models\FullBackup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * P06 (owner, 2026-12-08): «include some information pertaining to ./ops.sh export-full <backup-name> <folder> along with
 * the full backup so a user who is not necessarily the sysops can "convert" the full backup to regular folders».
 *
 *   <full-backups>/README.txt, convert-to-folders.{py,ps1,cmd}   the tools (resources/backup-tools), copied in and
 *                                                                kept up to date: a backup read with no application,
 *                                                                Docker or server (not an encrypted one)
 *   <full-backups>/copies/<name>/README.txt                      what this folder is and the three ways to ordinary
 *                                                                folders (the page, the tools, ./ops.sh export-full)
 *
 * The per-backup README holds no data (no counts, no names of files): it is written for encrypted backups too. Nothing
 * here may stop a backup: every error is logged and passed over. Nothing reads these files: collect() and closeStale()
 * look only at copies/<name pattern> and store/, a restore reads the manifest and the database by name.
 */
final class BackupTools
{
    public const README = 'README.txt';

    /** The tools as the application ships them */
    public static function source(): string
    {
        return resource_path('backup-tools');
    }

    /**
     * Copies every file of source() into the full backups' folder $root when missing or different (written as a
     * temporary file and renamed: never half a file). Not into a folder that does not exist, and not while the old
     * layout's folder (plires) is next to it: a full-backups folder made then would stop BackupLayout::adopt() for ever.
     *
     * @return int the files written
     */
    public static function install(string $root): int
    {
        $root = rtrim($root, '/');
        try {
            if (! is_dir($root) || file_exists(dirname($root).'/'.BackupLayout::LEGACY_ROOT)) {
                return 0;
            }
            $written = 0;
            foreach (@scandir(self::source()) ?: [] as $name) {
                $from = self::source().'/'.$name;
                if ($name[0] === '.' || ! is_file($from)) {
                    continue;
                }
                $bytes = file_get_contents($from);   // as they are: the .cmd and .ps1 keep their CRLF
                if ($bytes !== false && str_ends_with($name, '.txt')) {
                    // P06 review: read in Notepad (old Windows shows LF as one line), whatever git checked out
                    $bytes = preg_replace("/\r?\n/", "\r\n", $bytes);
                }
                if ($bytes === false || @file_get_contents($root.'/'.$name) === $bytes) {
                    continue;
                }
                if (self::put($root.'/'.$name, $bytes, str_ends_with($name, '.py') ? 0755 : 0644)) {
                    $written++;
                }
            }

            return $written;
        } catch (\Throwable $e) {
            Log::warning('Full backup: the conversion tools were not copied', ['folder' => $root, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Every backup of $root (copies/<name>) without a README.txt gets one (backups made before P06).
     *
     * @return int the READMEs written
     */
    public static function backfill(string $root): int
    {
        $dir = rtrim($root, '/').'/'.FullBackups::DIR;
        $written = 0;
        try {
            foreach (@scandir($dir) ?: [] as $name) {
                $folder = $dir.'/'.$name;
                if (! preg_match(FullBackups::NAME_PATTERN, $name) || ! is_dir($folder) || file_exists($folder.'/'.self::README)) {
                    continue;
                }
                $encrypted = ! is_file($folder.'/'.FullBackups::MANIFEST) && is_file($folder.'/'.FullBackups::MANIFEST.Sealed::SUFFIX);
                $row = FullBackup::where('name', $name)->where('directory', rtrim($root, '/'))->first();
                $madeAt = $row?->finished_at ?? self::madeAt($name) ?? CarbonImmutable::createFromTimestamp((int) filemtime($folder));
                if (self::put($folder.'/'.self::README, self::readme($name, $madeAt, $encrypted), 0644)) {
                    $written++;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Full backup: a README.txt was not written', ['folder' => $dir, 'error' => $e->getMessage()]);
        }

        return $written;
    }

    /** install() and backfill() in every folder that holds good backups (a folder chosen before the current one too) */
    public static function refresh(): void
    {
        try {
            $roots = FullBackup::where('status', FullBackup::OK)->whereNotNull('directory')->distinct()->pluck('directory');
        } catch (\Throwable $e) {
            Log::warning('Full backup: the backups\' folders were not read for the conversion tools', ['error' => $e->getMessage()]);

            return;
        }
        foreach ($roots as $root) {
            if (is_dir((string) $root)) {
                self::install((string) $root);
                self::backfill((string) $root);
            }
        }
    }

    /** The time in a backup's name (full-2026-12-08_101500), or null */
    public static function madeAt(string $name): ?CarbonImmutable
    {
        if (! preg_match('/^(?:full|plires)-(\d{4}-\d{2}-\d{2}_\d{6})/', $name, $m)) {
            return null;
        }
        $at = CarbonImmutable::createFromFormat('Y-m-d_His', $m[1]);

        return $at === false ? null : $at;
    }

    /**
     * The README.txt of one backup's folder: Greek, then English; short lines (read in Notepad, CRLF).
     */
    public static function readme(string $name, CarbonImmutable $madeAt, bool $encrypted): string
    {
        $at = $madeAt->format('d/m/Y H:i');
        $lines = [
            'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: πλήρες αντίγραφο ασφαλείας',
            '(English below)',
            '',
            "Αυτός ο φάκελος είναι ένα πλήρες αντίγραφο ασφαλείας ($name),",
            "της $at: η βάση δεδομένων και όλα τα αρχεία της εφαρμογής.",
            ...($encrypted ? ['Είναι κρυπτογραφημένο.'] : []),
            'Τα αρχεία του βρίσκονται στον φάκελο ../../store με ονόματα-αποτυπώματα',
            '(όχι με τα πραγματικά τους), γι\' αυτό δεν ανοίγουν από εδώ.',
            '',
            'Για να το έχετε ως κανονικούς φακέλους (database.sql.gz και files/',
            'με τα πραγματικά ονόματα των αρχείων):',
            '',
            '1) Διαχειριστής της εφαρμογής: σελίδα «Αντίγραφα ασφαλείας», κουμπί',
            '   «Εξαγωγή σε φακέλους» στη γραμμή αυτού του αντιγράφου. Γράφεται στο',
            "   full-backups/exports/$name",
            '2) Χωρίς την εφαρμογή'.($encrypted ? ' (ΟΧΙ για αυτό το αντίγραφο: είναι κρυπτογραφημένο):' : ' (όχι για κρυπτογραφημένο αντίγραφο):'),
            '   Windows: διπλό κλικ στο ..\\..\\convert-to-folders.cmd',
            '   Linux/macOS, από αυτόν τον φάκελο:',
            "     python3 ../../convert-to-folders.py $name <φάκελος>",
            '3) Υπεύθυνος του διακομιστή:',
            "   ./ops.sh export-full $name <φάκελος>",
            '',
            ...($encrypted ? [
                'ΠΡΟΣΟΧΗ: το αντίγραφο είναι κρυπτογραφημένο. Μόνο οι τρόποι 1 και 3',
                'το ανοίγουν: το κλειδί είναι στο αρχείο .env του διακομιστή.',
                'Η εξαγωγή του ΔΕΝ είναι κρυπτογραφημένη.',
                '',
            ] : []),
            'Μην αλλάζετε και μη διαγράφετε αρχεία εδώ: τα διαχειρίζεται η εφαρμογή.',
            'Κρατήστε το ιδιωτικό: περιέχει τα πρωτόκολλα και τα συνημμένα τους.',
            'Δεν περιέχει το αρχείο .env (κωδικοί, κλειδιά).',
            'Επαναφορά στην εφαρμογή μόνο από τη σελίδα «Αντίγραφα ασφαλείας»',
            '(Επαναφορά) ή με ./ops.sh restore-full, όχι από αυτόν τον φάκελο.',
            '',
            '----------------------------------------------------------------------',
            'Electronic Protocol ΘΗΣΕΑΣ: full backup',
            '',
            "This folder is one full backup ($name), made $at:",
            'the database and every file of the application.',
            ...($encrypted ? ['It is encrypted.'] : []),
            'Its files are in ../../store under fingerprint names (not their real',
            'names), so they cannot be opened from here.',
            '',
            'To get it as ordinary folders (database.sql.gz and files/ under the',
            'real names):',
            '',
            '1) Administrator of the application: page «Αντίγραφα ασφαλείας», button',
            '   «Εξαγωγή σε φακέλους» on this backup\'s row. Written to',
            "   full-backups/exports/$name",
            '2) Without the application'.($encrypted ? ' (NOT for this backup: it is encrypted):' : ' (not for an encrypted backup):'),
            '   Windows: double-click ..\\..\\convert-to-folders.cmd',
            '   Linux/macOS, from this folder:',
            "     python3 ../../convert-to-folders.py $name <folder>",
            '3) System operator of the server:',
            "   ./ops.sh export-full $name <folder>",
            '',
            ...($encrypted ? [
                'NOTE: this backup is encrypted. Only ways 1 and 3 can open it: the key',
                'is in the server\'s .env file. Its export is NOT encrypted.',
                '',
            ] : []),
            'Do not change or delete files here: the application manages them.',
            'Keep it private: it holds the protocols and their attachments.',
            'The .env file (passwords, keys) is not included.',
            'To restore, use the page «Αντίγραφα ασφαλείας» (Επαναφορά) or',
            './ops.sh restore-full, not this folder.',
            '',
        ];

        return implode("\r\n", $lines);
    }

    /** Written as a temporary file next to it, then renamed (never half a file) */
    private static function put(string $path, string $bytes, int $mode): bool
    {
        $tmp = dirname($path).'/.'.basename($path).'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp, $bytes) !== strlen($bytes)) {
            @unlink($tmp);
            Log::warning('Full backup: a file was not written', ['file' => $path]);

            return false;
        }
        @chmod($tmp, $mode);
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            Log::warning('Full backup: a file was not written', ['file' => $path]);

            return false;
        }

        return true;
    }
}
