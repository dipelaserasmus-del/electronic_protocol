<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * B10: a complete, checked dump of the database with mysqldump, compressed.
 * R6q: used by the full backup only (App\Services\Backups\FullBackups), written where it is told; the database-only
 * copies of the backups page (R6c, `arxeio/backups/<db>_back_<YmdHis>.sql.gz`) are gone.
 *
 * The old code ran `mysqldump … | gzip > file` through the shell and checked only gzip's exit code, so a failed
 * dump left an empty .gz and reported success. Here mysqldump runs without a shell (arguments as an array), the
 * password goes in a private temporary options file (not on the command line), the result is checked
 * ("-- Dump completed" at the end) and only then compressed. Any failure throws and leaves no file behind.
 */
class DatabaseBackup
{
    /** The folder of the backups inside the files (a protocol may not use the folder «backups»: Z03, Z17b) */
    public const DIR = 'arxeio/backups';

    public function __construct(private ?string $configuredBinary = null) {}

    /** Writes the whole database, compressed and checked, to $target (a .sql.gz path); nothing is left on a failure */
    public function dump(string $target): void
    {
        $connection = config('database.default');
        $db = config("database.connections.$connection");
        if (($db['driver'] ?? null) !== 'mysql' && ($db['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('Το αντίγραφο υποστηρίζεται μόνο για βάση MySQL/MariaDB.');
        }

        $binary = $this->binary();
        // R6q: not in storage/app, whose files the full backup copies
        $tmpDir = storage_path('framework');
        $options = tempnam($tmpDir, 'dumpcnf');
        $sql = tempnam($tmpDir, 'dumpsql');
        try {
            chmod($options, 0600);
            file_put_contents($options, "[client]\n".
                'user="'.$this->quote($db['username'])."\"\n".
                'password="'.$this->quote((string) $db['password'])."\"\n");

            $args = [
                $binary,
                '--defaults-extra-file='.$options,   // must be the first option
                ...$this->hostArgs($db),
                '--single-transaction',              // consistent copy without locking the app
                '--quick',
                '--no-tablespaces',                  // otherwise MySQL ≥ 8.0.21 needs the PROCESS privilege
                '--default-character-set=utf8mb4',
                '--result-file='.$sql,
                $db['database'],
            ];
            $process = new Process($args, null, null, null, 600);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('Το mysqldump απέτυχε: '.$this->firstLine($process->getErrorOutput()));
            }
            if (! $this->dumpCompleted($sql)) {
                throw new RuntimeException('Το mysqldump δεν ολοκλήρωσε το αρχείο: '.$this->firstLine($process->getErrorOutput()));
            }

            $this->gzip($sql, $target);
        } catch (\Throwable $e) {
            @unlink($target);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            @unlink($options);
            @unlink($sql);
        }
    }

    /**
     * R6s: replaces the whole database with a dump (.sql.gz) made by dump(): every table is dropped, then the dump is
     * streamed into the mysql client (no shell; the password in a private options file, as for the dump). Throws on any
     * failure; the caller (FullRestores) puts the safety backup back then.
     * R6v: $connection loads it elsewhere (the test restore's scratch database), never the default one.
     * R6u: an encrypted dump (database.sql.gz.enc) is decrypted first into a temporary file of the server (gzip cannot
     * read through the decrypting stream), checked whole by its authentication before any table is dropped, then removed.
     */
    public function load(string $source, ?string $connection = null): void
    {
        if (\App\Services\Backups\Sealed::isSealed($source)) {
            $plain = \App\Services\Backups\FullBackups::tempPath(self::plainName($source));
            try {
                \App\Services\Backups\Sealed::unsealTo($source, $plain);
                $this->load($plain, $connection);
            } finally {
                @unlink($plain);
            }

            return;
        }
        $default = config('database.default');
        $connection ??= $default;
        $db = config("database.connections.$connection");
        if (($db['driver'] ?? null) !== 'mysql' && ($db['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('Η επαναφορά υποστηρίζεται μόνο για βάση MySQL/MariaDB.');
        }
        // review of R6v: another connection (the test restore's) is checked on the server before any table is dropped:
        // the database it really uses must be the one it names, and never the application's own
        if ($connection !== $default) {
            $actual = DB::connection($connection)->selectOne('SELECT DATABASE() AS d')->d ?? null;
            $live = DB::connection($default)->selectOne('SELECT DATABASE() AS d')->d ?? null;
            if ($actual === null || $actual !== ($db['database'] ?? null) || $actual === $live) {
                throw new RuntimeException('Η σύνδεση «'.$connection.'» δεν είναι στη δική της βάση ('.($actual ?? '—')
                    .'): δεν φορτώνεται τίποτα, για να μη σβηστεί η βάση της εφαρμογής.');
            }
        }
        $in = @gzopen($source, 'rb');
        if ($in === false) {
            throw new RuntimeException('Δεν διαβάζεται το αρχείο της βάσης '.basename($source).'.');
        }
        $client = $this->client();
        $options = tempnam(storage_path('framework'), 'loadcnf');
        try {
            chmod($options, 0600);
            file_put_contents($options, "[client]\n".
                'user="'.$this->quote($db['username'])."\"\n".
                'password="'.$this->quote((string) $db['password'])."\"\n");

            // tables only this version has (newer than the dump) must not survive with today's rows
            $conn = DB::connection($connection);
            $conn->statement('SET FOREIGN_KEY_CHECKS=0');
            foreach ($conn->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
                $conn->statement('DROP TABLE `'.str_replace('`', '``', array_values((array) $row)[0]).'`');
            }
            $conn->statement('SET FOREIGN_KEY_CHECKS=1');

            // Z33 (C25): --binary-mode, so the input is SQL only: in a piped input the client otherwise runs its own
            // commands too (`\! <shell command>`, `\. <file>`, `system …`), and a dump changed on the backups' disk would run
            // them here as www-data. It keeps DELIMITER (mysqldump's routines) and loads mysqldump's output unchanged
            $process = new Process([$client, '--defaults-extra-file='.$options, ...$this->hostArgs($db),
                '--default-character-set=utf8mb4', '--binary-mode', $db['database']], null, null, null, 3600);
            $process->setInput((function () use ($in) {
                while (! gzeof($in)) {
                    $chunk = gzread($in, 1 << 20);
                    if ($chunk === false) {
                        throw new RuntimeException('Το αρχείο της βάσης είναι κατεστραμμένο.');
                    }
                    yield $chunk;
                }
            })());
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Η φόρτωση της βάσης απέτυχε: '.$this->firstLine($process->getErrorOutput()));
            }
            $conn->reconnect();
            \App\Services\Archive\DetachedYears::forget();   // AR01c: the detached years as the loaded database has them
        } finally {
            gzclose($in);
            @unlink($options);
        }
    }

    private static function plainName(string $source): string
    {
        $name = basename($source);

        return str_ends_with($name, \App\Services\Backups\Sealed::SUFFIX) ? substr($name, 0, -strlen(\App\Services\Backups\Sealed::SUFFIX)) : $name;
    }

    /** The mysql client: next to MYSQLDUMP_PATH if that is set, else mysql / mariadb on PATH */
    private function client(): string
    {
        $configured = trim((string) $this->configuredBinary);
        if ($configured !== '' && $this->isDumpBinary($configured)) {
            $dir = dirname(str_replace('\\', '/', $configured));
            foreach (['mysql', 'mariadb', 'mysql.exe'] as $name) {
                if (is_file($dir.'/'.$name) && is_executable($dir.'/'.$name)) {
                    return $dir.'/'.$name;
                }
            }
        }
        $finder = new ExecutableFinder;
        foreach (['mysql', 'mariadb'] as $candidate) {
            if ($found = $finder->find($candidate)) {
                return $found;
            }
        }
        throw new RuntimeException('Δεν βρέθηκε το πρόγραμμα mysql για τη φόρτωση της βάσης.');
    }

    /** The configured mysqldump if valid, otherwise mysqldump / mariadb-dump found on PATH. */
    public function binary(): string
    {
        $configured = trim((string) $this->configuredBinary);
        if ($configured !== '' && $this->isDumpBinary($configured) && is_file($configured) && is_executable($configured)) {
            return $configured;
        }
        $finder = new ExecutableFinder;
        foreach (['mysqldump', 'mariadb-dump'] as $candidate) {
            if ($found = $finder->find($candidate)) {
                return $found;
            }
        }
        throw new RuntimeException("Δεν βρέθηκε το mysqldump (MYSQLDUMP_PATH: \"$configured\"). Ορίστε τη διαδρομή του στη μεταβλητή MYSQLDUMP_PATH του .env.");
    }

    /** Only mysqldump / mariadb-dump may be run, whatever MYSQLDUMP_PATH says. */
    private function isDumpBinary(string $path): bool
    {
        return (bool) preg_match('/^(mysqldump|mariadb-dump)(\.exe)?$/i', basename(str_replace('\\', '/', $path)));
    }

    private function hostArgs(array $db): array
    {
        if (! empty($db['unix_socket'])) {
            return ['--socket='.$db['unix_socket']];
        }

        return ['--host='.($db['host'] ?? '127.0.0.1'), '--port='.($db['port'] ?? 3306), '--protocol=TCP'];
    }

    private function quote(string $value): string
    {
        return addcslashes($value, "\\\"\n\r");
    }

    private function dumpCompleted(string $file): bool
    {
        $size = @filesize($file);
        if (! $size) {
            return false;
        }
        $fh = fopen($file, 'rb');
        fseek($fh, max(0, $size - 512));
        $tail = stream_get_contents($fh);
        fclose($fh);

        return str_contains($tail, '-- Dump completed');
    }

    /**
     * Compresses $source into $target and proves the result: every write must be complete, and the finished file
     * must decompress to exactly the source's size (zlib buffers, so a full disk can otherwise go unnoticed).
     */
    public function gzip(string $source, string $target): void
    {
        $failed = new RuntimeException('Δεν ήταν δυνατή η εγγραφή του αρχείου backup (γεμάτος δίσκος ή δικαιώματα;).');
        $in = @fopen($source, 'rb');
        $out = @gzopen($target, 'wb6');
        if (! $in || ! $out) {
            throw $failed;
        }
        try {
            while (! feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === false || ($chunk !== '' && @gzwrite($out, $chunk) !== strlen($chunk))) {
                    throw $failed;
                }
            }
        } finally {
            fclose($in);
            $closed = @gzclose($out);
        }
        $expected = filesize($source);
        if (! $closed || $this->gunzippedSize($target, $expected) !== $expected) {
            throw $failed;
        }
    }

    /** Size of the decompressed content (reading stops past $limit), or -1 if it cannot be read. */
    private function gunzippedSize(string $file, int $limit): int
    {
        $fh = @gzopen($file, 'rb');
        if (! $fh) {
            return -1;
        }
        $size = 0;
        while (! gzeof($fh) && $size <= $limit) {
            $chunk = @gzread($fh, 1 << 20);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $size += strlen($chunk);
        }
        gzclose($fh);

        return $size;
    }

    private function firstLine(string $text): string
    {
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line !== '' && ! str_contains($line, 'Using a password')) {
                return mb_substr($line, 0, 300);
            }
        }

        return 'άγνωστο σφάλμα';
    }
}
