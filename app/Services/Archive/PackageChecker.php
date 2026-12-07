<?php

namespace App\Services\Archive;

use PDO;
use Throwable;

/**
 * AR00: checks a year package (format 1) against itself: every file against SHA256SUMS, nothing missing and nothing
 * more, manifest.json against its schema, the database against the manifest (counts, files, numbers, dates). ΘΗΣΕΑΣ
 * checks a package after writing it and again before removing a year (AR01a / AR01b); ΑΡΙΑΔΝΗ keeps its own copy of
 * this check. Read-only: it never changes the package. Messages in Greek: the administrators read them.
 */
final class PackageChecker
{
    /** @var list<string> */
    private array $problems = [];

    /** @var callable(int, int): void|null */
    private $tick = null;

    /**
     * @param  bool  $full  false: sizes only (quick); true: every file's SHA-256 and SQLite's integrity_check
     * @param  callable(int, int): void|null  $tick  AR01b: told before each file (done, total); it may throw
     *                                              App\Services\Backups\Cancelled to stop the check (passed on)
     * @return array{ok: bool, problems: list<string>, manifest: array<string, mixed>|null}
     */
    public function check(string $dir, bool $full = true, ?callable $tick = null): array
    {
        $this->problems = [];
        $this->tick = $tick;
        $manifest = null;
        try {
            $manifest = $this->run(rtrim($dir, '/'), $full);
        } catch (\App\Services\Backups\Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->problems[] = 'Ο έλεγχος διακόπηκε: '.$e->getMessage();
        }

        return ['ok' => $this->problems === [], 'problems' => $this->problems, 'manifest' => $manifest];
    }

    /** @return array<string, mixed>|null */
    private function run(string $dir, bool $full): ?array
    {
        if (! is_dir($dir)) {
            $this->problems[] = "Δεν υπάρχει ο φάκελος $dir.";

            return null;
        }
        foreach (PackageFormat::REQUIRED as $name) {
            if (! is_file("$dir/$name")) {
                $this->problems[] = "Λείπει το $name.";
            }
        }
        if (! is_file("$dir/manifest.json") || ! is_file("$dir/SHA256SUMS")) {
            return null;
        }

        $manifest = json_decode((string) file_get_contents("$dir/manifest.json"), true);
        if (! is_array($manifest)) {
            $this->problems[] = 'Το manifest.json δεν διαβάζεται (δεν είναι JSON).';

            return null;
        }
        if (($manifest['format'] ?? null) !== PackageFormat::FORMAT) {
            $this->problems[] = 'Άγνωστη μορφή πακέτου ('.json_encode($manifest['format'] ?? null).'): χρειάζεται νεότερη έκδοση για να διαβαστεί.';

            return $manifest;
        }
        $before = count($this->problems);
        $this->validate($manifest, PackageFormat::manifestSchema(), 'manifest');
        if (count($this->problems) > $before) {
            return $manifest;   // the rest reads the manifest's fields: only once they are right
        }

        $sums = $this->sums($dir);
        $this->files($dir, $sums, $full);
        $this->manifestFiles($dir, $manifest, $sums);
        if (is_file("$dir/year.sqlite")) {
            $this->database($dir, $manifest, $sums, $full);
        }

        return $manifest;
    }

    /** @return array<string, string> path => sha256, as SHA256SUMS lists them */
    private function sums(string $dir): array
    {
        $sums = [];
        foreach (preg_split('/\r?\n/', (string) file_get_contents("$dir/SHA256SUMS")) ?: [] as $i => $line) {
            if ($line === '') {
                continue;
            }
            if (! preg_match('/^([0-9a-f]{64}) [ *](.+)$/', $line, $m) || ! self::safe($m[2])) {
                $this->problems[] = 'SHA256SUMS, γραμμή '.($i + 1).': δεν διαβάζεται.';

                continue;
            }
            if (isset($sums[$m[2]])) {
                $this->problems[] = "SHA256SUMS: το {$m[2]} γράφεται δύο φορές.";
            }
            $sums[$m[2]] = $m[1];
        }

        return $sums;
    }

    /** Every listed file is there with its hash; every file there is listed (SHA256SUMS aside). */
    private function files(string $dir, array $sums, bool $full): void
    {
        $present = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $file) {
            $path = substr($file->getPathname(), strlen($dir) + 1);
            // review of AR00: a link may point outside the package (or be gone on another disk): a package holds only
            // its own files, so a link is never accepted, whatever it points to
            if ($file->isLink()) {
                $this->problems[] = "Το $path είναι σύνδεσμος (symlink): ένα πακέτο έχει μόνο δικά του αρχεία.";
            } elseif ($file->isFile()) {
                $present[$path] = $file->getPathname();
            }
        }
        unset($present['SHA256SUMS']);
        $i = 0;
        foreach ($sums as $path => $sha) {
            $this->tick && ($this->tick)($i++, count($sums));
            if (is_link("$dir/$path")) {
                continue;   // said above
            }
            if (! isset($present[$path])) {
                $this->problems[] = "Λείπει το αρχείο $path.";
            } elseif ($full && hash_file('sha256', $present[$path]) !== $sha) {
                $this->problems[] = "Το αρχείο $path άλλαξε ή χάλασε (το SHA-256 δεν ταιριάζει).";
            }
        }
        foreach (array_diff_key($present, $sums) as $path => $_) {
            $this->problems[] = "Το αρχείο $path δεν ανήκει στο πακέτο (δεν είναι στο SHA256SUMS).";
        }
    }

    /** The manifest's files: in SHA256SUMS with the same hash, their size and count as the manifest says. */
    private function manifestFiles(string $dir, array $manifest, array $sums): void
    {
        $bytes = 0;
        foreach ($manifest['files'] as $f) {
            $bytes += $f['size'];
            if (($sums[$f['path']] ?? null) !== $f['sha256']) {
                $this->problems[] = "manifest: το {$f['path']} δεν είναι στο SHA256SUMS με το ίδιο SHA-256.";
            }
            // review of AR00: also the quick check finds a file cut short (a copy that stopped half-way)
            if (self::safe($f['path']) && is_file("$dir/{$f['path']}") && ! is_link("$dir/{$f['path']}") && filesize("$dir/{$f['path']}") !== $f['size']) {
                $this->problems[] = "Το αρχείο {$f['path']} έχει άλλο μέγεθος από το manifest (".filesize("$dir/{$f['path']}")." αντί για {$f['size']} bytes).";
            }
        }
        if (count($manifest['files']) !== $manifest['counts']['files'] || $bytes !== $manifest['counts']['bytes']) {
            $this->problems[] = 'manifest: τα αρχεία ('.count($manifest['files']).", $bytes bytes) δεν ταιριάζουν με τα counts.";
        }
        if (($sums['year.sqlite'] ?? null) !== $manifest['database']['sha256']) {
            $this->problems[] = 'manifest: το SHA-256 του year.sqlite δεν ταιριάζει με το SHA256SUMS.';
        }
    }

    private function database(string $dir, array $manifest, array $sums, bool $full): void
    {
        foreach (['year.sqlite-wal', 'year.sqlite-journal', 'year.sqlite-shm'] as $extra) {
            if (is_file("$dir/$extra")) {
                $this->problems[] = "Υπάρχει το $extra: η βάση δεν έκλεισε σωστά.";
            }
        }
        if (filesize("$dir/year.sqlite") !== $manifest['database']['size']) {
            $this->problems[] = 'manifest: το μέγεθος του year.sqlite δεν ταιριάζει.';
        }
        $db = self::open("$dir/year.sqlite");
        $one = fn (string $sql) => $db->query($sql)->fetchColumn();

        if ((int) $one('PRAGMA user_version') !== PackageFormat::FORMAT) {
            $this->problems[] = 'year.sqlite: άλλη μορφή από το manifest.';
        }
        $integrity = $one($full ? 'PRAGMA integrity_check' : 'PRAGMA quick_check');
        if ($integrity !== 'ok') {
            $this->problems[] = "year.sqlite: η βάση είναι χαλασμένη ($integrity).";

            return;
        }
        $package = $db->query('SELECT key, value FROM package')->fetchAll(PDO::FETCH_KEY_PAIR);
        if ((int) ($package['year'] ?? 0) !== $manifest['year'] || (int) ($package['format'] ?? 0) !== $manifest['format']) {
            $this->problems[] = 'year.sqlite: άλλο έτος ή μορφή από το manifest.';
        }

        $c = $manifest['counts'];
        $counts = [
            'protocols' => 'SELECT COUNT(*) FROM protocols',
            'assignments' => 'SELECT COUNT(*) FROM assignments',
            'attachments' => 'SELECT COUNT(*) FROM attachments',
            'deleted_attachments' => 'SELECT COUNT(*) FROM attachments WHERE deleted_at IS NOT NULL OR deleted_protocol IS NOT NULL',
            'deleted_protocols' => 'SELECT COUNT(*) FROM deleted_protocols',
            'missing_files' => 'SELECT COUNT(*) FROM missing_files',
            'history' => 'SELECT COUNT(*) FROM history',
            'folders' => 'SELECT COUNT(*) FROM folders',
            'users' => 'SELECT COUNT(*) FROM users',
        ];
        foreach ($counts as $key => $sql) {
            if ((int) $one($sql) !== $c[$key]) {
                $this->problems[] = "year.sqlite: $key ".$one($sql).", το manifest λέει {$c[$key]}.";
            }
        }

        // the files: the same rows as the manifest's, in the same order
        $rows = $db->query('SELECT id, number, path, size, sha256 FROM attachments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $listed = array_map(fn ($f) => [$f['attachment'], $f['path'], $f['size'], $f['sha256']], $manifest['files']);
        $stored = array_map(fn ($r) => [(int) $r['id'], $r['path'], (int) $r['size'], $r['sha256']], $rows);
        if ($listed !== $stored) {
            $this->problems[] = 'year.sqlite: τα συνημμένα δεν ταιριάζουν με τα αρχεία του manifest.';
        }

        // every protocol's page is in the package
        foreach ($db->query('SELECT number, page FROM protocols') as $p) {
            if (! isset($sums[$p['page']])) {
                $this->problems[] = "Λείπει η σελίδα του πρωτοκόλλου {$p['number']} ({$p['page']}).";
            }
        }

        // numbers and dates
        $first = $one('SELECT MIN(number) FROM protocols');
        $last = $one('SELECT MAX(number) FROM protocols');
        $missing = [];
        if ($first !== null) {
            $have = array_flip(array_map('intval', $db->query('SELECT number FROM protocols')->fetchAll(PDO::FETCH_COLUMN)));
            for ($n = (int) $first; $n <= (int) $last; $n++) {
                isset($have[$n]) || $missing[] = $n;
            }
        }
        $numbers = ['first' => $first === null ? null : (int) $first, 'last' => $last === null ? null : (int) $last, 'missing' => $missing];
        // review of AR00: JSON objects have no order: the fields compared one by one (the list of missing numbers in order)
        $listed = $manifest['numbers'];
        if ([$numbers['first'], $numbers['last'], $numbers['missing']] !== [$listed['first'], $listed['last'], $listed['missing']]) {
            $this->problems[] = 'year.sqlite: οι αριθμοί (πρώτος, τελευταίος, κενά) δεν ταιριάζουν με το manifest.';
        }
        $dates = ['first' => $one('SELECT MIN(date) FROM protocols'), 'last' => $one('SELECT MAX(date) FROM protocols')];
        if ([$dates['first'], $dates['last']] !== [$manifest['dates']['first'], $manifest['dates']['last']]) {
            $this->problems[] = 'year.sqlite: οι ημερομηνίες δεν ταιριάζουν με το manifest.';
        }
    }

    /** Read-only and immutable: no lock, no journal — also on a read-only disk or a network share. */
    public static function open(string $file): PDO
    {
        $db = new PDO('sqlite:file:'.str_replace(['%', '?', '#'], ['%25', '%3f', '%23'], $file).'?mode=ro&immutable=1', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        return $db;
    }

    /** A relative path inside the package: no "..", no absolute path, no backslash. */
    public static function safe(string $path): bool
    {
        return $path !== '' && $path[0] !== '/' && ! str_contains($path, '\\')
            && ! in_array('..', explode('/', $path), true) && ! in_array('', explode('/', $path), true);
    }

    /** The subset of JSON Schema the manifest uses: type, const, required, properties, items, pattern, minimum, maximum. */
    private function validate(mixed $value, array $schema, string $at): void
    {
        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $this->problems[] = "$at: πρέπει να είναι ".json_encode($schema['const'], JSON_UNESCAPED_UNICODE).'.';

            return;
        }
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $actual = match (true) {
                $value === null => 'null',
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_string($value) => 'string',
                is_array($value) && array_is_list($value) && ($value !== [] || in_array('array', $types, true)) => 'array',
                is_array($value) => 'object',
                default => 'unknown',
            };
            if (! in_array($actual, $types, true) && ! ($actual === 'integer' && in_array('number', $types, true))) {
                $this->problems[] = "$at: πρέπει να είναι ".implode(' ή ', $types).", είναι $actual.";

                return;
            }
        }
        if (is_string($value) && isset($schema['pattern']) && ! preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value)) {
            $this->problems[] = "$at: δεν έχει τη σωστή μορφή.";
        }
        if (is_int($value) && ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum']))) {
            $this->problems[] = "$at: εκτός ορίων.";
        }
        if (is_array($value) && ! array_is_list($value) || (is_array($value) && $value === [] && isset($schema['properties']))) {
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $value)) {
                    $this->problems[] = "$at.$key: λείπει.";
                }
            }
            foreach ($schema['properties'] ?? [] as $key => $sub) {
                if (array_key_exists($key, $value)) {
                    $this->validate($value[$key], $sub, "$at.$key");
                }
            }
        } elseif (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                $this->validate($item, $schema['items'], "{$at}[$i]");
            }
        }
    }
}
