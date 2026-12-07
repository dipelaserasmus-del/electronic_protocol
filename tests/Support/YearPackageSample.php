<?php

namespace Tests\Support;

use App\Services\Archive\PackageFormat;
use PDO;

/**
 * AR00: a small, valid year package (format 1) of invented data, written by hand to test the checker and the format.
 * AR01a's writer makes real ones; this stays the smallest example of the contract. Protocols 1, 2 and 4 of 2019
 * (3 is missing), three attachments (one in the trash) and a deleted protocol with its file.
 */
final class YearPackageSample
{
    public static function write(string $dir, int $year = 2019): void
    {
        @mkdir($dir, 0777, true);
        $db = new PDO("sqlite:$dir/year.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec(PackageFormat::schemaSql());

        $protocols = [
            [1, "$year-01-07", 'Φ.2.1', 'Αίτηση άδειας εκπαιδευτικού', 'Δ/νση Π.Ε. Δοκιμής', 'Μαρία Παπαδοπούλου'],
            [2, "$year-01-08", 'Φ.11', 'Πρόσκληση σε σύσκεψη', 'Δήμος Δοκιμής', 'Νίκος Γεωργίου'],
            [4, "$year-03-15", 'Φ.2.1', 'ΑΝΑΣΤΟΛΗ ΛΕΙΤΟΥΡΓΊΑΣ σχολικών μονάδων', 'Περιφέρεια Δοκιμής', 'Μαρία Παπαδοπούλου'],
        ];
        $p = $db->prepare('INSERT INTO protocols (number, date, folder, subject, in_authority, registered_by, registered_at, handlers, page, search)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($protocols as [$n, $date, $folder, $subject, $from, $by]) {
            $p->execute([$n, $date, $folder, $subject, $from, $by, $date.'T09:00:00+02:00', $by,
                PackageFormat::protocolPage($n), PackageFormat::fold("$folder $subject $from $by")]);
        }
        $db->exec("INSERT INTO protocols_fts (protocols_fts) VALUES ('rebuild')");
        $db->exec("INSERT INTO assignments VALUES (1, 'Μαρία Παπαδοπούλου', 'handle'), (2, 'Νίκος Γεωργίου', 'handle'), (2, 'Μαρία Παπαδοπούλου', 'inform')");
        $db->exec("INSERT INTO deleted_protocols VALUES (1, 3, '$year-02-01', 'Καταχωρίστηκε κατά λάθος', 'Φ.11', 'Νίκος Γεωργίου', 'Μαρία Παπαδοπούλου', '$year-02-01T10:00:00+02:00', '{}')");
        $db->exec("INSERT INTO history (at, user, action, label, number, changes) VALUES ('$year-01-07T09:00:00+02:00', 'Μαρία Παπαδοπούλου', 'protocol.created', 'Πρωτόκολλο: Δημιουργία', 1, '{}'),
            ('$year-02-01T10:00:00+02:00', 'Μαρία Παπαδοπούλου', 'protocol.deleted', 'Πρωτόκολλο: Διαγραφή', 3, '{}')");
        $db->exec("INSERT INTO folders VALUES ('Φ.2.1', 'Άδειες εκπαιδευτικών', 5, NULL, NULL), ('Φ.11', 'Συσκέψεις', NULL, NULL, NULL)");
        $db->exec("INSERT INTO users VALUES ('Μαρία Παπαδοπούλου', 'maria'), ('Νίκος Γεωργίου', 'nikos')");

        $files = [
            // [number, deleted protocol, name, content, deleted_at]
            [1, null, 'Αίτηση: άδεια?.pdf', "%PDF-1.4 sample 1\n", null],
            [4, null, 'Απόφαση.pdf', "%PDF-1.4 sample 4\n", null],
            [4, null, 'παλιό.docx', "old draft\n", "$year-03-16T08:00:00+02:00"],
            [null, 1, 'λάθος.pdf', "%PDF-1.4 wrong\n", null],
        ];
        $dates = [1 => "$year-01-07", 2 => "$year-01-08", 4 => "$year-03-15"];
        $a = $db->prepare('INSERT INTO attachments (id, number, deleted_protocol, name, path, mime, size, sha256, deleted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $manifestFiles = [];
        foreach ($files as $i => [$n, $deleted, $name, $content, $deletedAt]) {
            $path = PackageFormat::filePath($n ? $dates[$n] : null, $n, $i + 1, $name, $deleted);
            @mkdir(dirname("$dir/$path"), 0777, true);
            file_put_contents("$dir/$path", $content);
            $sha = hash('sha256', $content);
            $a->execute([$i + 1, $n, $deleted, $name, $path, 'application/pdf', strlen($content), $sha, $deletedAt]);
            $manifestFiles[] = ['path' => $path, 'size' => strlen($content), 'sha256' => $sha, 'attachment' => $i + 1, 'number' => $n];
        }
        $created = ($year + 5).'-01-15T21:30:00+02:00';
        foreach (['format' => '1', 'year' => (string) $year, 'created_at' => $created, 'application' => 'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ', 'version' => 'test', 'organization' => 'Σχολείο Δοκιμής'] as $k => $v) {
            $db->prepare('INSERT INTO package VALUES (?, ?)')->execute([$k, $v]);
        }
        $db->exec("INSERT INTO columns VALUES (1, 'number', 'Αρ. πρωτοκόλλου'), (2, 'date', 'Ημ/νία πρωτοκόλλου'), (3, 'folder', 'Φάκελος'), (4, 'subject', 'Θέμα')");
        $db = null;   // closed: no journal left

        foreach ([1, 2, 4] as $n) {
            @mkdir("$dir/protocols", 0777, true);
            file_put_contents("$dir/".PackageFormat::protocolPage($n), "<!DOCTYPE html><html lang=\"el\"><title>$n/$year</title></html>\n");
        }
        file_put_contents("$dir/index.html", "<!DOCTYPE html><html lang=\"el\"><title>$year</title></html>\n");
        file_put_contents("$dir/README.txt", "Αρχείο πρωτοκόλλου έτους $year.\n");
        file_put_contents("$dir/register.csv", "\u{FEFF}Αρ. πρωτοκόλλου;Θέμα\n1;Αίτηση άδειας εκπαιδευτικού\n");

        $manifest = [
            'format' => 1, 'kind' => 'year-package', 'year' => $year, 'created_at' => $created,
            'generator' => ['application' => 'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ', 'version' => 'test', 'organization' => 'Σχολείο Δοκιμής'],
            'counts' => ['protocols' => 3, 'assignments' => 3, 'attachments' => 4, 'deleted_attachments' => 2, 'deleted_protocols' => 1, 'missing_files' => 0,
                'history' => 2, 'folders' => 2, 'users' => 2, 'files' => 4, 'bytes' => array_sum(array_column($manifestFiles, 'size'))],
            'numbers' => ['first' => 1, 'last' => 4, 'missing' => [3]],
            'dates' => ['first' => "$year-01-07", 'last' => "$year-03-15"],
            'database' => ['path' => 'year.sqlite', 'size' => filesize("$dir/year.sqlite"), 'sha256' => hash_file('sha256', "$dir/year.sqlite")],
            'files' => $manifestFiles,
        ];
        file_put_contents("$dir/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        self::writeSums($dir);
    }

    /** SHA256SUMS of every file but itself, sorted, as `sha256sum` writes them. */
    public static function writeSums(string $dir): void
    {
        $lines = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($dir) + 1);
            if ($f->isFile() && $rel !== 'SHA256SUMS') {
                $lines[$rel] = hash_file('sha256', $f->getPathname()).'  '.$rel;
            }
        }
        ksort($lines, SORT_STRING);
        file_put_contents("$dir/SHA256SUMS", implode("\n", $lines)."\n");
    }
}
