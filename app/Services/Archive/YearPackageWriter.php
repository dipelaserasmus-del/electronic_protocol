<?php

namespace App\Services\Archive;

use App\Models\Attachment;
use App\Models\TrashedProtocol;
use App\Support\AppVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;

/**
 * AR01a (owner, 2026-12-07): writes one protocol year as a year package, format 1 (docs/ARCHIVE-PACKAGE.md), into the
 * archive folder: <root>/.<year>.partial first, checked there by PackageChecker (every file read again from the
 * archive disk), then renamed to <root>/<year>. The application's data is only read.
 *
 * year.sqlite is built in storage/framework and copied: SQLite's locks are unreliable on a network share. Each file is
 * hashed while it is copied; the year is compared before and after (counts and last changes), so a year changed while
 * it was written fails instead of giving a package that is not what the application holds.
 */
class YearPackageWriter   // not final: a test changes the year while it is written
{
    /** The register's columns: package column => application column (null: made here), with the Greek labels */
    public const COLUMNS = [
        'number' => ['protocolnum', 'Αρ. πρωτοκόλλου'],
        'date' => ['protocoldate', 'Ημ/νία πρωτοκόλλου'],
        'folder' => ['fakelos', 'Φάκελος'],
        'subject' => ['thema', 'Θέμα'],
        'in_number' => ['in_num', 'Αρ. εισερχομένου'],
        'in_date' => ['in_date', 'Ημ/νία εισερχομένου'],
        'in_place' => ['in_topos_ekdosis', 'Τόπος έκδοσης'],
        'in_authority' => ['in_arxi_ekdosis', 'Αρχή έκδοσης'],
        'recipient' => ['in_paraliptis', 'Παραλήπτης'],
        'in_summary' => ['in_perilipsi', 'Περίληψη εισερχομένου'],
        'due_date' => ['diekp_eos', 'Διεκπεραίωση έως'],
        'out_date' => ['out_date', 'Ημ/νία εξερχομένου'],
        'out_to' => ['out_to', 'Απευθύνεται'],
        'out_summary' => ['out_perilipsi', 'Περίληψη εξερχομένου'],
        'done_date' => ['diekp_date', 'Διεκπεραιώθηκε την'],
        'related' => ['sxetiko', 'Σχετικοί αριθμοί'],
        'keywords' => ['keywords', 'Λέξεις κλειδιά'],
        'remarks' => ['paratiriseis', 'Παρατηρήσεις'],
        'handlers' => [null, 'Διεκπεραίωση (χρήστες)'],
        'informed' => [null, 'Ενημέρωση (χρήστες)'],
        'registered_by' => [null, 'Καταχωρίστηκε από'],
        'registered_at' => ['created_at', 'Καταχωρίστηκε'],
        'changed_at' => ['updated_at', 'Τελευταία αλλαγή'],
        'ada' => [null, 'ΑΔΑ'],
    ];

    /** Text columns folded into protocols.search */
    private const SEARCHED = ['folder', 'subject', 'in_number', 'in_place', 'in_authority', 'recipient', 'in_summary',
        'out_to', 'out_summary', 'related', 'keywords', 'remarks', 'handlers', 'informed', 'registered_by', 'ada'];

    private const DATES = ['date', 'in_date', 'due_date', 'out_date', 'done_date'];

    private const TIMES = ['registered_at', 'changed_at'];

    private const CHUNK = 1048576;

    /** @var array<string, string> path => sha256 of every file written */
    private array $sums = [];

    /** @var array<int, string> user id => name */
    private array $users = [];

    /** @var array<string, string> name => username, the users named in the package */
    private array $named = [];

    /** AR01c: the year's full digest (DetachedYears::digest()) the last package was written from */
    public ?string $digest = null;

    /** AR01b: the year's fingerprint() the last package was written from (the lock's quick check) */
    public ?string $fingerprint = null;

    /** @var callable(string): void */
    private $progress;

    /** @var callable(): void */
    private $stopIfCancelled;

    /**
     * @param  callable(string): void|null  $progress  told what is being done (shown on the page)
     * @param  callable(): void|null  $stopIfCancelled  throws to stop (the caller removes the partial folder)
     * @return array<string, mixed> the manifest of the package written
     */
    public function write(int $year, string $root, ?callable $progress = null, ?callable $stopIfCancelled = null): array
    {
        $this->progress = $progress ?? fn () => null;
        $this->stopIfCancelled = $stopIfCancelled ?? fn () => null;
        $this->sums = [];
        $this->named = [];
        $this->users = DB::table('users')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $usernames = DB::table('users')->pluck('username', 'name')->all();

        $root = rtrim($root, '/');
        $partial = $root.'/.'.$year.'.partial';
        File::deleteDirectory($partial);
        File::ensureDirectoryExists($partial);
        $db = self::tempDatabase($year);
        $before = self::fingerprint($year);
        $this->digest = null;
        $this->fingerprint = null;
        $digest = DetachedYears::digest($year);   // AR01c: everything of the year, compared after writing too

        try {
            $pdo = new PDO('sqlite:'.$db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec(PackageFormat::schemaSql());
            $pdo->exec('PRAGMA journal_mode = DELETE');
            $pdo->beginTransaction();

            ($this->progress)('Το μητρώο');
            $protocols = $this->protocols($year);
            $ids = array_keys($protocols);
            $deleted = TrashedProtocol::where('etos', $year)->orderBy('id')->get();
            $files = $this->attachments($ids, $protocols, $deleted);

            $this->insertPackage($pdo, $year, $files);
            $this->insertProtocols($pdo, $protocols);
            $this->insertDeleted($pdo, $deleted);
            $history = $this->insertHistory($pdo, $protocols, $deleted);
            $this->insertFolders($pdo);
            $missing = $this->copyFiles($pdo, $files, $partial);
            foreach ($this->named as $name => $_) {
                $pdo->prepare('INSERT OR IGNORE INTO users VALUES (?, ?)')->execute([$name, $usernames[$name] ?? null]);
            }
            $pdo->commit();
            $pdo->exec("INSERT INTO protocols_fts (protocols_fts) VALUES ('rebuild')");
            $pdo->exec('VACUUM');

            ($this->progress)('Οι σελίδες');
            $this->pages($pdo, $year, $partial);
            $this->csv($pdo, $partial);
            $counts = $this->counts($pdo);
            $pdo = null;   // closed: one file, no journal

            $this->copy($db, $partial.'/year.sqlite', 'year.sqlite');
            $manifest = $this->manifest($year, $partial, $counts, $files, $missing, $history);
            $this->writeFile($partial, 'README.txt', $this->readme($year, $manifest));
            $this->writeFile($partial, 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            ksort($this->sums, SORT_STRING);
            file_put_contents($partial.'/SHA256SUMS', implode('', array_map(fn ($p, $h) => "$h  $p\n", array_keys($this->sums), $this->sums)));
        } finally {
            @unlink($db);
            @unlink($db.'-journal');
        }

        ($this->progress)('Έλεγχος του πακέτου στον φάκελο του αρχείου');
        ($this->stopIfCancelled)();
        $check = (new PackageChecker)->check($partial);
        if (! $check['ok']) {
            throw new RuntimeException("Ο έλεγχος του πακέτου βρήκε προβλήματα:\n- ".implode("\n- ", array_slice($check['problems'], 0, 20)));
        }
        if (self::fingerprint($year) !== $before || DetachedYears::digest($year) !== $digest) {
            throw new RuntimeException("Το έτος $year άλλαξε όσο γραφόταν το πακέτο (καταχώριση ή αλλαγή): δοκιμάστε ξανά.");
        }
        ($this->stopIfCancelled)();   // review of AR01a: a cancel asked during the check is honoured before publishing
        $this->putInPlace($root, $year, $partial);
        self::writeRootIndex($root);
        $this->digest = $digest;
        $this->fingerprint = $before;

        return $manifest;
    }

    /** What changes when anything of the year changes: compared before and after writing */
    public static function fingerprint(int $year): string
    {
        $p = DB::table('protocols')->where('etos', $year)->selectRaw('COUNT(*) c, MAX(updated_at) u, MAX(id) i')->first();
        $a = DB::table('attachments')->join('protocols', 'protocols.id', '=', 'attachments.protocol_id')->where('protocols.etos', $year)
            ->selectRaw('COUNT(*) c, MAX(attachments.updated_at) u, MAX(attachments.deleted_at) d')->first();
        $t = DB::table('trashed_protocols')->where('etos', $year)->selectRaw('COUNT(*) c, MAX(id) i')->first();
        // review of AR01a: the files of the year's deleted protocols too (one purged meanwhile)
        $d = DB::table('attachments')->whereIn('protocol_id', DB::table('trashed_protocols')->where('etos', $year)->select('protocol_id'))
            ->selectRaw('COUNT(*) c, MAX(updated_at) u')->first();
        // every change of a protocol or an attachment leaves a history entry, also two in the same second
        $h = DB::table('audit_log')->join('protocols', 'protocols.id', '=', 'audit_log.protocol_id')->where('protocols.etos', $year)->max('audit_log.id');

        return json_encode([$p, $a, $t, $h, $d]);
    }

    /**
     * AR01b: what a package of the year counts, as the application's rows say now (raw: hidden years too): its
     * protocols, their assignments, every attachment row (also in the trash and of deleted protocols: the package's
     * attachments plus its missing files), the deleted protocols, the history.
     *
     * @return array{protocols: int, assignments: int, attachments: int, deleted_protocols: int, history: int}
     */
    public static function databaseCounts(int $year): array
    {
        $p = fn () => DB::table('protocols')->select('id')->where('etos', $year);
        $t = fn () => DB::table('trashed_protocols')->select('protocol_id')->where('etos', $year);

        return [
            'protocols' => DB::table('protocols')->where('etos', $year)->count(),
            'assignments' => DB::table('protocol_assignments')->whereIn('protocol_id', $p())->count(),
            'attachments' => DB::table('attachments')->where(fn ($q) => $q->whereIn('protocol_id', $p())->orWhereIn('protocol_id', $t()))->count(),
            'deleted_protocols' => DB::table('trashed_protocols')->where('etos', $year)->count(),
            'history' => DB::table('audit_log')->where(fn ($q) => $q->whereIn('protocol_id', $p())->orWhereIn('protocol_id', $t()))->count(),
        ];
    }

    /**
     * AR01b: null when the package's counts (its manifest's `counts`) are the application's rows of the year now,
     * else what differs.
     */
    public static function countsProblem(array $packageCounts, int $year): ?string
    {
        $db = self::databaseCounts($year);
        $package = [
            'protocols' => (int) ($packageCounts['protocols'] ?? -1),
            'assignments' => (int) ($packageCounts['assignments'] ?? -1),
            'attachments' => (int) ($packageCounts['attachments'] ?? -1) + (int) ($packageCounts['missing_files'] ?? 0),
            'deleted_protocols' => (int) ($packageCounts['deleted_protocols'] ?? -1),
            'history' => (int) ($packageCounts['history'] ?? -1),
        ];
        $differ = [];
        foreach ($db as $key => $n) {
            if ($package[$key] !== $n) {
                $differ[] = "$key: πακέτο {$package[$key]}, εφαρμογή $n";
            }
        }

        return $differ === [] ? null : 'Οι εγγραφές του έτους '.$year.' διαφέρουν από το πακέτο ('.implode('; ', $differ).').';
    }

    public static function tempDatabase(int $year): string
    {
        File::ensureDirectoryExists(storage_path('framework/archive'));

        return storage_path('framework/archive/year-'.$year.'-'.bin2hex(random_bytes(4)).'.sqlite');
    }

    /** @return array<int, array<string, mixed>> protocol id => the package's row (number order) */
    private function protocols(int $year): array
    {
        $assignments = [];
        DB::table('protocol_assignments')->join('protocols', 'protocols.id', '=', 'protocol_assignments.protocol_id')
            ->where('protocols.etos', $year)->orderBy('protocol_assignments.id')
            ->get(['protocol_assignments.protocol_id', 'protocol_assignments.user_id', 'protocol_assignments.type'])
            ->each(function ($a) use (&$assignments) {
                $assignments[$a->protocol_id][] = [$this->name($a->user_id), strtolower((string) $a->type) === 'e' ? 'inform' : 'handle'];
            });
        $ada = [];
        DB::table('attachments')->join('protocols', 'protocols.id', '=', 'attachments.protocol_id')->where('protocols.etos', $year)
            ->whereNull('attachments.deleted_at')->whereNotNull('attachments.ada')->where('attachments.ada', '<>', '')
            ->orderBy('attachments.id')->get(['attachments.protocol_id', 'attachments.ada'])
            ->each(function ($a) use (&$ada) {
                $ada[$a->protocol_id][] = $a->ada;
            });

        $rows = [];
        foreach (DB::table('protocols')->where('etos', $year)->orderBy('protocolnum')->cursor() as $p) {
            $rows[(int) $p->id] = $this->row((array) $p, $assignments[$p->id] ?? [], $ada[$p->id] ?? []);
        }

        return $rows;
    }

    /** One protocol as the package writes it (also a deleted protocol's data) */
    private function row(array $p, array $assignments, array $ada): array
    {
        $row = [];
        foreach (self::COLUMNS as $column => [$source]) {
            $row[$column] = $source === null ? null : ($p[$source] ?? null);
        }
        foreach (self::DATES as $c) {
            $row[$c] = self::date($row[$c]);
        }
        foreach (self::TIMES as $c) {
            $row[$c] = self::time($row[$c]);
        }
        foreach ($row as $c => $v) {
            $row[$c] = is_string($v) && trim($v) === '' ? null : $v;
        }
        $row['number'] = (int) $row['number'];
        $row['handlers'] = implode(', ', array_unique(array_column(array_filter($assignments, fn ($a) => $a[1] === 'handle'), 0))) ?: null;
        $row['informed'] = implode(', ', array_unique(array_column(array_filter($assignments, fn ($a) => $a[1] === 'inform'), 0))) ?: null;
        $row['registered_by'] = isset($p['user_id']) ? $this->name($p['user_id']) : null;
        $row['ada'] = implode(', ', array_unique($ada)) ?: null;
        $row['_assignments'] = $assignments;

        return $row;
    }

    /**
     * Every attachment of the year: the protocols' (also in the trash) and those of deleted protocols.
     *
     * @return list<array{attachment: Attachment, number: ?int, date: ?string, deleted_protocol: ?int}>
     */
    private function attachments(array $ids, array $protocols, $deleted): array
    {
        $files = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (Attachment::withTrashed()->whereIn('protocol_id', $chunk)->orderBy('id')->get() as $a) {
                $p = $protocols[$a->protocol_id];
                $files[] = ['attachment' => $a, 'number' => $p['number'], 'date' => $p['date'], 'deleted_protocol' => null];
            }
        }
        foreach ($deleted as $i => $t) {
            // review of AR01a: every attachment of the deleted protocol, also one trashed on its own before the protocol
            // was deleted (the trash's record lists only those trashed with it): the package is the only copy left
            foreach (Attachment::withTrashed()->where('protocol_id', $t->protocol_id)->orderBy('id')->get() as $a) {
                $files[] = ['attachment' => $a, 'number' => null, 'date' => null, 'deleted_protocol' => $i + 1];
            }
        }
        usort($files, fn ($x, $y) => [$x['number'] === null, $x['number'], $x['deleted_protocol'], $x['attachment']->id]
            <=> [$y['number'] === null, $y['number'], $y['deleted_protocol'], $y['attachment']->id]);

        return $files;
    }

    private function insertPackage(PDO $pdo, int $year, array $files): void
    {
        $values = ['format' => (string) PackageFormat::FORMAT, 'year' => (string) $year, 'created_at' => CarbonImmutable::now()->toIso8601String(),
            'application' => self::application(), 'version' => self::version(), 'organization' => self::organization()];
        $s = $pdo->prepare('INSERT INTO package VALUES (?, ?)');
        foreach ($values as $k => $v) {
            $s->execute([$k, $v]);
        }
        $s = $pdo->prepare('INSERT INTO columns VALUES (?, ?, ?)');
        $i = 0;
        foreach (self::COLUMNS as $column => [, $label]) {
            $s->execute([++$i, $column, $label]);
        }
    }

    private function insertProtocols(PDO $pdo, array $protocols): void
    {
        $columns = array_keys(self::COLUMNS);
        $s = $pdo->prepare('INSERT INTO protocols ('.implode(', ', $columns).', page, search) VALUES ('.str_repeat('?, ', count($columns)).'?, ?)');
        $a = $pdo->prepare('INSERT INTO assignments VALUES (?, ?, ?)');
        foreach ($protocols as $row) {
            $values = array_map(fn ($c) => $row[$c], $columns);
            $s->execute([...$values, PackageFormat::protocolPage($row['number']), self::search($row)]);
            foreach ($row['_assignments'] as [$user, $type]) {
                $a->execute([$row['number'], $user, $type]);
            }
            $row['registered_by'] && $this->named[$row['registered_by']] = true;
        }
    }

    private function insertDeleted(PDO $pdo, $deleted): void
    {
        $s = $pdo->prepare('INSERT INTO deleted_protocols VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($deleted as $i => $t) {
            $data = $t->data ?? [];
            $row = $this->row((array) ($data['protocol'] ?? []), array_map(fn ($a) => [$this->name($a['user_id'] ?? null), strtolower((string) ($a['type'] ?? '')) === 'e' ? 'inform' : 'handle'],
                (array) ($data['assignments'] ?? [])), []);
            unset($row['_assignments']);
            $s->execute([$i + 1, (int) $t->protocolnum, self::date($t->protocoldate?->format('Y-m-d')), $t->thema, $t->fakelos,
                $this->name($t->user_id), $this->name($t->deleted_by), self::time($t->deleted_at), json_encode($row, JSON_UNESCAPED_UNICODE)]);
        }
    }

    /** @return int the rows of history */
    private function insertHistory(PDO $pdo, array $protocols, $deleted): int
    {
        $numbers = [];
        $deletedIds = [];
        foreach ($protocols as $id => $row) {
            $numbers[$id] = $row['number'];
        }
        foreach ($deleted as $i => $t) {
            $numbers[(int) $t->protocol_id] = (int) $t->protocolnum;
            $deletedIds[(int) $t->protocol_id] = $i + 1;   // review of AR01a: its number may have been given again
        }
        $s = $pdo->prepare('INSERT INTO history (at, user, action, label, number, deleted_protocol, changes, context) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $actions = \App\Services\Audit\AuditPresenter::ACTIONS;
        $types = \App\Services\Audit\AuditPresenter::TYPES;
        $n = 0;
        foreach (array_chunk(array_keys($numbers), 1000) as $chunk) {
            foreach (DB::table('audit_log')->whereIn('protocol_id', $chunk)->orderBy('id')->cursor() as $h) {
                $user = $h->user_id ? $this->name($h->user_id, $h->username) : $h->username;
                $label = trim(($h->entity_type ? ($types[$h->entity_type] ?? $h->entity_type).': ' : '').($actions[$h->action] ?? $h->action));
                $s->execute([self::time($h->created_at), $user, trim(($h->entity_type ? $h->entity_type.'.' : '').$h->action, '.'),
                    $label, $numbers[(int) $h->protocol_id] ?? null, $deletedIds[(int) $h->protocol_id] ?? null, $h->changes, $h->context]);
                $n++;
            }
        }

        return $n;
    }

    private function insertFolders(PDO $pdo): void
    {
        $s = $pdo->prepare('INSERT OR IGNORE INTO folders VALUES (?, ?, ?, ?, ?)');
        foreach (DB::table('keepvalues')->orderBy('fakelos')->get() as $f) {
            $s->execute([$f->fakelos, $f->describe ?: null, $f->keep ?: null, $f->keep_alt ?: null, $f->remarks ?: null]);
        }
    }

    /** @return int files the application lists but no longer has */
    private function copyFiles(PDO $pdo, array $files, string $partial): int
    {
        $s = $pdo->prepare('INSERT INTO attachments VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $m = $pdo->prepare('INSERT INTO missing_files VALUES (?, ?, ?, ?, ?)');
        $total = count($files);
        $id = 0;
        $missing = 0;
        $seq = [];
        foreach ($files as $i => $f) {
            ($this->stopIfCancelled)();
            if ($i % 50 === 0) {
                ($this->progress)('Αρχεία: '.$i.' από '.$total);
            }
            $a = $f['attachment'];
            $stored = $a->storedFilePath();
            $deletedAt = $a->deleted_at ? self::time($a->deleted_at) : null;
            if ($stored === null) {
                $m->execute([$f['number'], $f['deleted_protocol'], (string) $a->name, self::time($a->created_at), $deletedAt]);
                $missing++;

                continue;
            }
            $key = $f['number'] ?? 'd'.$f['deleted_protocol'];
            $seq[$key] = ($seq[$key] ?? 0) + 1;
            $path = PackageFormat::filePath($f['date'], $f['number'], $seq[$key], (string) ($a->name ?: basename($stored)), $f['deleted_protocol']);
            [$size, $sha] = $this->copy(Storage::path($stored), $partial.'/'.$path, $path);
            $deletedBy = $a->deleted_by ? $this->name($a->deleted_by) : null;
            $s->execute([++$id, $f['number'], $f['deleted_protocol'], (string) ($a->name ?: basename($stored)), $path, $a->mimeType ?: null,
                $size, $sha, $a->ada ?: null, self::time($a->created_at), $deletedAt, $deletedBy, $a->keep ?: null,
                $a->expires ? $a->expires->format('Y-m-d') : null]);
        }

        return $missing;
    }

    /** @return array{0: int, 1: string} size and sha256 of the copy */
    private function copy(string $from, string $to, string $path): array
    {
        File::ensureDirectoryExists(dirname($to));
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException("Δεν αντιγράφεται το $path.");
        }
        $hash = hash_init('sha256');
        $size = 0;
        try {
            while (! feof($in)) {
                $chunk = fread($in, self::CHUNK);
                if ($chunk === false) {
                    throw new RuntimeException("Δεν διαβάζεται το $path.");
                }
                hash_update($hash, $chunk);
                $size += strlen($chunk);
                if (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException("Δεν γράφεται το $path (γέμισε ο δίσκος;).");
                }
            }
        } finally {
            fclose($in);
            fclose($out);
        }

        return [$size, $this->sums[$path] = hash_final($hash)];
    }

    private function writeFile(string $partial, string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($partial.'/'.$path));
        if (file_put_contents($partial.'/'.$path, $content) !== strlen($content)) {
            throw new RuntimeException("Δεν γράφεται το $path (γέμισε ο δίσκος;).");
        }
        $this->sums[$path] = hash('sha256', $content);
    }

    /** The pages: index.html with its search, a page per protocol, the register by month, the deleted protocols */
    private function pages(PDO $pdo, int $year, string $partial): void
    {
        $labels = array_map(fn ($c) => $c[1], self::COLUMNS);
        $organization = self::organization();
        $common = ['year' => $year, 'organization' => $organization, 'labels' => $labels, 'application' => self::application(),
            'show' => fn (string $column, $value) => self::shown($column, $value), 'href' => fn (string $path) => self::href($path)];

        $files = [];
        foreach ($pdo->query('SELECT * FROM attachments ORDER BY id', PDO::FETCH_ASSOC) as $a) {
            $files[$a['number'] ?? 'd'.$a['deleted_protocol']][] = $a;
        }
        $assignments = [];
        foreach ($pdo->query('SELECT * FROM assignments', PDO::FETCH_ASSOC) as $a) {
            $assignments[$a['number']][] = $a;
        }
        $history = [];
        foreach ($pdo->query('SELECT * FROM history WHERE number IS NOT NULL AND deleted_protocol IS NULL ORDER BY at, id', PDO::FETCH_ASSOC) as $h) {
            $history[$h['number']][] = $h;
        }
        $missing = [];
        foreach ($pdo->query('SELECT * FROM missing_files', PDO::FETCH_ASSOC) as $m) {
            $missing[$m['number'] ?? 'd'.$m['deleted_protocol']][] = $m;
        }

        $register = [];
        $months = [];
        $protocols = $pdo->query('SELECT * FROM protocols ORDER BY number')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($protocols as $i => $p) {
            ($this->stopIfCancelled)();
            $n = (int) $p['number'];
            $this->writeFile($partial, $p['page'], view('archive.protocol', $common + [
                'p' => $p, 'files' => $files[$n] ?? [], 'missing' => $missing[$n] ?? [], 'assignments' => $assignments[$n] ?? [],
                'history' => $history[$n] ?? [], 'previous' => $protocols[$i - 1]['page'] ?? null, 'next' => $protocols[$i + 1]['page'] ?? null,
            ])->render());
            $month = $p['date'] ? substr($p['date'], 0, 7) : 'undated';
            $months[$month][] = $p;
            $register[] = [$n, $p['date'], $p['folder'], $p['subject'], $p['in_authority'] ?: $p['out_to'], count($files[$n] ?? []), $p['search']];
        }
        ksort($months);
        foreach ($months as $month => $rows) {
            $this->writeFile($partial, "register/$month.html", view('archive.month', $common + ['month' => $month, 'rows' => $rows, 'months' => array_keys($months)])->render());
        }
        $deleted = $pdo->query('SELECT * FROM deleted_protocols ORDER BY number, id')->fetchAll(PDO::FETCH_ASSOC);
        $this->writeFile($partial, 'register/deleted.html', view('archive.deleted', $common + ['deleted' => $deleted, 'files' => $files, 'missing' => $missing])->render());
        $this->writeFile($partial, 'assets/register.js', 'window.ARIADNE_REGISTER = '.json_encode(['year' => $year, 'organization' => $organization,
            'columns' => ['number', 'date', 'folder', 'subject', 'from_to', 'files', 'search'], 'rows' => $register], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).";\n");
        foreach (['style.css', 'search.js'] as $asset) {
            $this->writeFile($partial, "assets/$asset", (string) file_get_contents(resource_path("archive/assets/$asset")));
        }
        $this->writeFile($partial, 'index.html', view('archive.index', $common + ['months' => array_keys($months),
            'count' => count($protocols), 'deletedCount' => count($deleted), 'folders' => array_values(array_unique(array_filter(array_column($protocols, 'folder'))))])->render());
    }

    /** register.csv: one row per protocol, the Greek labels, UTF-8 with BOM and «;» (Excel in Greek opens it as it is) */
    private function csv(PDO $pdo, string $partial): void
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\u{FEFF}");
        fputcsv($out, array_map(fn ($c) => $c[1], self::COLUMNS), ';', '"', '');
        foreach ($pdo->query('SELECT '.implode(', ', array_keys(self::COLUMNS)).' FROM protocols ORDER BY number', PDO::FETCH_NUM) as $row) {
            // Z17c: a cell starting with = + - @ would be a formula to Excel: kept as text
            fputcsv($out, array_map(fn ($v) => $v === null ? '' : \App\Livewire\AuditHistory::csvText((string) $v), $row), ';', '"', '');
        }
        rewind($out);
        $this->writeFile($partial, 'register.csv', (string) stream_get_contents($out));
        fclose($out);
    }

    /** @return array<string, int> */
    private function counts(PDO $pdo): array
    {
        $one = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();

        return [
            'protocols' => $one('SELECT COUNT(*) FROM protocols'),
            'assignments' => $one('SELECT COUNT(*) FROM assignments'),
            'attachments' => $one('SELECT COUNT(*) FROM attachments'),
            'deleted_attachments' => $one('SELECT COUNT(*) FROM attachments WHERE deleted_at IS NOT NULL OR deleted_protocol IS NOT NULL'),
            'deleted_protocols' => $one('SELECT COUNT(*) FROM deleted_protocols'),
            'missing_files' => $one('SELECT COUNT(*) FROM missing_files'),
            'history' => $one('SELECT COUNT(*) FROM history'),
            'folders' => $one('SELECT COUNT(*) FROM folders'),
            'users' => $one('SELECT COUNT(*) FROM users'),
            'first' => $pdo->query('SELECT MIN(number) FROM protocols')->fetchColumn(),
            'last' => $pdo->query('SELECT MAX(number) FROM protocols')->fetchColumn(),
            'first_date' => $pdo->query('SELECT MIN(date) FROM protocols')->fetchColumn(),
            'last_date' => $pdo->query('SELECT MAX(date) FROM protocols')->fetchColumn(),
            'numbers' => $pdo->query('SELECT number FROM protocols')->fetchAll(PDO::FETCH_COLUMN),
            'files' => $pdo->query('SELECT id, number, path, size, sha256 FROM attachments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    private function manifest(int $year, string $partial, array $counts, array $files, int $missing, int $history): array
    {
        $first = $counts['first'] === null || $counts['first'] === false ? null : (int) $counts['first'];
        $last = $counts['last'] === null || $counts['last'] === false ? null : (int) $counts['last'];
        $have = array_flip(array_map('intval', $counts['numbers']));
        $gaps = [];
        for ($n = $first ?? 1; $first !== null && $n <= $last; $n++) {
            isset($have[$n]) || $gaps[] = $n;
        }
        $list = array_map(fn ($f) => ['path' => $f['path'], 'size' => (int) $f['size'], 'sha256' => $f['sha256'],
            'attachment' => (int) $f['id'], 'number' => $f['number'] === null ? null : (int) $f['number']], $counts['files']);

        return [
            'format' => PackageFormat::FORMAT,
            'kind' => PackageFormat::KIND,
            'year' => $year,
            'created_at' => CarbonImmutable::now()->toIso8601String(),
            'generator' => ['application' => self::application(), 'version' => self::version(), 'organization' => self::organization()],
            'counts' => [
                'protocols' => $counts['protocols'], 'assignments' => $counts['assignments'], 'attachments' => $counts['attachments'],
                'deleted_attachments' => $counts['deleted_attachments'], 'deleted_protocols' => $counts['deleted_protocols'],
                'missing_files' => $counts['missing_files'], 'history' => $counts['history'], 'folders' => $counts['folders'],
                'users' => $counts['users'], 'files' => count($list), 'bytes' => array_sum(array_column($list, 'size')),
            ],
            'numbers' => ['first' => $first, 'last' => $last, 'missing' => $gaps],
            'dates' => ['first' => $counts['first_date'] ?: null, 'last' => $counts['last_date'] ?: null],
            'database' => ['path' => 'year.sqlite', 'size' => filesize($partial.'/year.sqlite'), 'sha256' => $this->sums['year.sqlite']],
            'files' => $list,
        ];
    }

    private function readme(int $year, array $m): string
    {
        return view('archive.readme', ['year' => $year, 'm' => $m, 'organization' => self::organization(), 'application' => self::application()])->render();
    }

    /** <root>/.<year>.partial becomes <root>/<year>; a package already there is renamed aside first, then removed */
    private function putInPlace(string $root, int $year, string $partial): void
    {
        $target = "$root/$year";
        $old = null;
        if (is_dir($target)) {
            $old = "$root/.$year.old-".date('YmdHis');
            if (! rename($target, $old)) {
                throw new RuntimeException("Δεν μετονομάζεται το παλιό πακέτο $target.");
            }
        }
        if (! rename($partial, $target)) {
            $old && rename($old, $target);
            throw new RuntimeException("Δεν μετονομάζεται το $partial σε $target.");
        }
        $old && File::deleteDirectory($old);
    }

    /** <root>/index.html: the years in the archive folder, each with its counts (written again after each package) */
    public static function writeRootIndex(string $root): void
    {
        $years = [];
        foreach (glob(rtrim($root, '/').'/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR) ?: [] as $dir) {
            $m = json_decode((string) @file_get_contents("$dir/manifest.json"), true);
            if (is_array($m) && ($m['kind'] ?? null) === PackageFormat::KIND) {
                $years[(int) basename($dir)] = $m;
            }
        }
        krsort($years);
        @file_put_contents(rtrim($root, '/').'/index.html', view('archive.root', ['years' => $years, 'organization' => self::organization(),
            'application' => self::application()])->render());
    }

    private function name(mixed $id, ?string $fallback = null): ?string
    {
        if ($id === null || $id === '') {
            return $fallback;
        }
        $name = $this->users[(int) $id] ?? $fallback ?? 'Χρήστης #'.(int) $id;
        $this->named[$name] = true;

        return $name;
    }

    /** A path of the package as a link: each part URL-encoded (review of AR01a: a name with «%20» or «#» kept its meaning in a URL) */
    public static function href(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /** A value as the pages show it to people: dates dd/mm/yyyy, times dd/mm/yyyy hh:mm (the data keeps ISO 8601) */
    public static function shown(string $column, mixed $value): string
    {
        $value = (string) $value;
        if ($value !== '' && in_array($column, self::DATES, true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return "$m[3]/$m[2]/$m[1]";
        }
        if ($value !== '' && (in_array($column, self::TIMES, true) || $column === 'time') && preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})/', $value, $m)) {
            return "$m[3]/$m[2]/$m[1] $m[4]";
        }

        return $value;
    }

    private static function search(array $row): string
    {
        return PackageFormat::fold(implode(' ', array_filter(array_map(fn ($c) => $row[$c] ?? null, self::SEARCHED), fn ($v) => $v !== null && $v !== '')));
    }

    private static function date(mixed $value): ?string
    {
        if ($value === null || $value === '' || str_starts_with((string) $value, '0000')) {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    private static function time(mixed $value): ?string
    {
        if ($value === null || $value === '' || str_starts_with((string) $value, '0000')) {
            return null;
        }

        return CarbonImmutable::parse($value, config('app.timezone'))->toIso8601String();
    }

    public static function application(): string
    {
        return 'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ';
    }

    /** The office's name (Ρυθμίσεις → Υπηρεσία/Οργανισμός), shown in every page's heading */
    public static function organization(): ?string
    {
        return trim((string) \App\Models\Config::getConfigValueOf('ipiresiasName')) ?: null;
    }

    /** The code that wrote the package (the commit), «άγνωστη» when it cannot be told */
    public static function version(): string
    {
        return AppVersion::commit() ?? 'άγνωστη';
    }
}
