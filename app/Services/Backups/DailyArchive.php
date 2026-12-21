<?php

namespace App\Services\Backups;

use App\Livewire\AuditHistory;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\TrashedProtocol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * R6p: one daily archive (zip): «protocols-<day>.csv» with every field of the protocols registered, changed or deleted
 * in the period (from, to], their attachments under «attachments/<year>/<number>/». Written as a hidden «.partial» file
 * and renamed when complete and checked, so a half-written archive never looks like a backup.
 * R6q: the whole database is no longer added on request: the full backup (FullBackups) holds it.
 */
final class DailyArchive
{
    /** daily-…zip; R6z: imerisio-… before the English names */
    public const NAME_PATTERN = '/^(daily|imerisio)-\d{4}-\d{2}-\d{2}_\d{4}(-\d+)?\.zip$/';

    /** Already compressed: stored as they are (zipping them again costs time and gains nothing) */
    private const STORED = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'gz', '7z', 'rar', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'mp3', 'mp4'];

    /** The CSV's columns: label => protocol field (or one of the computed columns below) */
    public const COLUMNS = [
        'Κατάσταση' => ':state',
        'Αρ. πρωτοκόλλου' => 'protocolnum',
        'Έτος' => 'etos',
        'Ημ/νία πρωτοκόλλου' => 'protocoldate',
        'Φάκελος' => 'fakelos',
        'Θέμα' => 'thema',
        'Αρ. εισερχομένου' => 'in_num',
        'Ημ/νία εισερχομένου' => 'in_date',
        'Τόπος έκδοσης' => 'in_topos_ekdosis',
        'Αρχή έκδοσης' => 'in_arxi_ekdosis',
        'Παραλήπτης' => 'in_paraliptis',
        'Περίληψη εισερχομένου' => 'in_perilipsi',
        'Διεκπεραίωση έως' => 'diekp_eos',
        'Ημ/νία εξερχομένου' => 'out_date',
        'Απευθύνεται' => 'out_to',
        'Περίληψη εξερχομένου' => 'out_perilipsi',
        'Διεκπεραιώθηκε την' => 'diekp_date',
        'Σχετικοί αριθμοί' => 'sxetiko',
        'Λέξεις κλειδιά' => 'keywords',
        'Παρατηρήσεις' => 'paratiriseis',
        'Διεκπεραίωση (χρήστες)' => ':handlers',
        'Ενημέρωση (χρήστες)' => ':informed',
        'Καταχωρίστηκε από' => ':user',
        'Καταχωρίστηκε' => 'created_at',
        'Τελευταία αλλαγή' => 'updated_at',
        'ΑΔΑ' => ':ada',
        'Συνημμένα (στο αρχείο zip)' => ':files',
    ];

    private const DATES = ['protocoldate', 'in_date', 'diekp_eos', 'out_date', 'diekp_date'];

    /**
     * The protocols of the period: registered or changed (their own times, the audit log, their attachments' times)
     * and deleted (the protocols' trash). $from null: from the start of $to's day.
     *
     * @return array{ids: list<int>, deleted: \Illuminate\Support\Collection<int, TrashedProtocol>}
     */
    public static function protocolsOf(?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from ??= $to->startOfDay()->subSecond();
        $in = fn ($q, string $column) => $q->where($column, '>', $from)->where($column, '<=', $to);
        $ids = Protocol::query()->where(fn ($q) => $q->where(fn ($q) => $in($q, 'created_at'))->orWhere(fn ($q) => $in($q, 'updated_at')))->pluck('id')
            ->merge(DB::table('audit_log')->whereNotNull('protocol_id')->where(fn ($q) => $in($q, 'created_at'))->distinct()->pluck('protocol_id'))
            ->merge(Attachment::withTrashed()->where(fn ($q) => $q->where(fn ($q) => $in($q, 'created_at'))
                ->orWhere(fn ($q) => $in($q, 'updated_at'))->orWhere(fn ($q) => $in($q, 'deleted_at')))->pluck('protocol_id'))
            ->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $deleted = TrashedProtocol::query()->where(fn ($q) => $in($q, 'deleted_at'))->orderBy('etos')->orderBy('protocolnum')->get();
        // a protocol deleted in the period is listed as deleted (its row is gone from protocols anyway)
        $ids = Protocol::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return ['ids' => $ids, 'deleted' => $deleted];
    }

    /**
     * Z33 (C29): where the day's CSV is written while the zip is made: storage/framework, never storage/app, whose files
     * every full backup holds (a run cut off left a CSV of protocol data there, copied by every later full backup)
     */
    public static function tempDir(): string
    {
        return storage_path('framework');
    }

    /**
     * Writes the archive into $dir as $name. Returns the counts for the list; throws with a Greek message on any
     * failure (nothing is left behind).
     *
     * @return array{protocols_new: int, protocols_changed: int, protocols_deleted: int, attachments: int, attachments_bytes: int, missing_files: int, size: int}
     */
    public function write(string $dir, string $name, CarbonImmutable $day, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Λείπει η επέκταση zip της PHP.');
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Ο φάκελος $dir δεν υπάρχει και δεν μπορεί να δημιουργηθεί.");
        }
        BackupPresence::mark($dir);   // Z57: its last backup deleted by hand leaves it empty, not unplugged
        $target = rtrim($dir, '/').'/'.$name;
        $partial = rtrim($dir, '/').'/.'.$name.'.partial';
        $csv = tempnam(self::tempDir(), 'dailycsv');
        $this->used = [];
        $this->added = [];
        $zip = new ZipArchive;
        try {
            @unlink($partial);
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException("Δεν ήταν δυνατή η δημιουργία του αρχείου στον φάκελο $dir (δικαιώματα;).");
            }
            ['ids' => $ids, 'deleted' => $deleted] = self::protocolsOf($from, $to);
            $stats = ['protocols_new' => 0, 'protocols_changed' => 0, 'protocols_deleted' => $deleted->count(),
                'attachments' => 0, 'attachments_bytes' => 0, 'missing_files' => 0];
            $entries = 0;
            $out = fopen($csv, 'w');
            fwrite($out, "\xEF\xBB\xBF");   // Excel reads UTF-8 with the BOM; «;» as the Greek Excel expects
            fputcsv($out, array_keys(self::COLUMNS), ';', '"', '');
            $names = User::pluck('name', 'id');
            $start = $from ?? $to->startOfDay()->subSecond();
            foreach (array_chunk($ids, 200) as $chunk) {
                $protocols = Protocol::with(['attachments', 'assignments'])->whereIn('id', $chunk)->orderBy('etos')->orderBy('protocolnum')->get();
                // review of R6p: files removed on their own in the period (in the trash until it is emptied) come too,
                // or a file uploaded and removed between two backups would be in none
                $removed = Attachment::onlyTrashed()->whereIn('protocol_id', $chunk)
                    ->where('deleted_at', '>', $start)->where('deleted_at', '<=', $to)->get()->groupBy('protocol_id');
                foreach ($protocols as $p) {
                    $new = $p->created_at !== null && $p->created_at->greaterThan($start);
                    $stats[$new ? 'protocols_new' : 'protocols_changed']++;
                    $files = $this->addFiles($zip, $p->attachments, (int) $p->etos, (int) $p->protocolnum, $stats, $entries);
                    $gone = $removed->get($p->id, collect());
                    foreach ($this->addFiles($zip, $gone, (int) $p->etos, (int) $p->protocolnum, $stats, $entries) as $f) {
                        $files[] = $f.' (αφαιρέθηκε, στον κάδο)';
                    }
                    $row = $this->row($p, $new ? 'Νέο' : 'Αλλαγή', $names, $files);
                    // review of R6p: the ΑΔΑ of rows removed in the period too (also ΑΔΑ-only rows, which have no file)
                    $row[self::column('ΑΔΑ')] = $this->withRemovedAda($row[self::column('ΑΔΑ')], $gone);
                    fputcsv($out, array_map(AuditHistory::csvText(...), $row), ';', '"', '');
                }
            }
            foreach ($deleted as $t) {
                $data = (array) ($t->data['protocol'] ?? $t->data ?? []);
                $fake = new Protocol;
                $fake->forceFill(array_intersect_key($data, array_flip(array_filter(self::COLUMNS, fn ($c) => $c[0] !== ':')))
                    + ['protocolnum' => $t->protocolnum, 'etos' => $t->etos, 'thema' => $t->thema, 'fakelos' => $t->fakelos]);
                // review of R6p: its files too (in the attachments' trash until it is emptied), so a protocol registered
                // and deleted between two backups is not lost with them
                // review of R6p: also its files removed on their own in the period, before the protocol went
                $trashed = $t->attachments()->get()->merge(Attachment::onlyTrashed()->where('protocol_id', $t->protocol_id)
                    ->whereNotIn('id', $t->data['attachments'] ?? [])->where('deleted_at', '>', $start)->where('deleted_at', '<=', $to)->get());
                $files = $this->addFiles($zip, $trashed, (int) $t->etos, (int) $t->protocolnum, $stats, $entries);
                // review of R6p: its assignments and ΑΔΑ from the snapshot and its trashed files, not blanks
                $fake->setRelation('attachments', $trashed);
                $fake->setRelation('assignments', collect($t->data['assignments'] ?? [])
                    ->map(fn ($r) => (new \App\Models\ProtocolAssignment)->forceFill(['user_id' => $r['user_id'] ?? null, 'type' => $r['type'] ?? null])));
                $row = $this->row($fake, 'Διαγράφηκε '.$t->deleted_at?->format('d/m/Y H:i').' (στον κάδο)', $names, $files);
                $row[array_search(':user', array_values(self::COLUMNS), true)] = (string) ($names[$t->user_id] ?? '');
                fputcsv($out, array_map(AuditHistory::csvText(...), $row), ';', '"', '');
            }
            // review of R6p: files removed in the period that no row above took: their protocol was deleted after the
            // period (a catch-up of several days), so it is in no period's list; a row of their own
            $left = Attachment::onlyTrashed()->where('deleted_at', '>', $start)->where('deleted_at', '<=', $to)
                ->whereNotIn('id', array_keys($this->added))->orderBy('id')->get()->groupBy('protocol_id');
            foreach ($left as $protocolId => $group) {
                $owner = Protocol::find($protocolId) ?? TrashedProtocol::where('protocol_id', $protocolId)->orderByDesc('id')->first();
                $files = $this->addFiles($zip, $group, (int) ($owner->etos ?? 0), (int) ($owner->protocolnum ?? 0), $stats, $entries);
                $row = array_fill_keys(array_keys(self::COLUMNS), '');
                $row['Κατάσταση'] = 'Αφαιρέθηκαν συνημμένα (στον κάδο)';
                $row['Αρ. πρωτοκόλλου'] = (string) ($owner->protocolnum ?? '');
                $row['Έτος'] = (string) ($owner->etos ?? '');
                $row['Θέμα'] = (string) ($owner->thema ?? '');
                $row['Συνημμένα (στο αρχείο zip)'] = implode("\n", $files);
                $row['ΑΔΑ'] = $this->withRemovedAda('', $group);
                fputcsv($out, array_map(AuditHistory::csvText(...), array_values($row)), ';', '"', '');
            }
            fclose($out);
            $zip->addFile($csv, 'protocols-'.$day->format('Y-m-d').'.csv');
            $entries++;

            if (! $zip->close()) {
                throw new RuntimeException('Το αρχείο zip δεν ολοκληρώθηκε: '.$zip->getStatusString().' (γεμάτος δίσκος;).');
            }
            $this->verify($partial, $entries);
            if (! @rename($partial, $target)) {
                throw new RuntimeException("Δεν ήταν δυνατή η μετονομασία του αρχείου στον φάκελο $dir.");
            }
            @chmod($target, 0664);

            return $stats + ['size' => (int) filesize($target)];
        } catch (\Throwable $e) {
            try {
                @$zip->close();
            } catch (\Throwable) {
            }
            @unlink($partial);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            @unlink($csv);
        }
    }

    /**
     * Copies the files of one protocol into attachments/<year>/<number>/, counting them; a row whose file is gone is
     * counted as missing. Returns the CSV's list (paths in the zip, missing ones by name).
     *
     * @param  iterable<Attachment>  $attachments
     * @return list<string>
     */
    private function addFiles(ZipArchive $zip, iterable $attachments, int $etos, int $num, array &$stats, int &$entries): array
    {
        $files = [];
        foreach ($attachments as $a) {
            $this->added[$a->id] = true;
            $stored = $a->savedPath ? $a->storedFilePath() : null;
            if ($a->savedPath && $stored === null) {
                $stats['missing_files']++;
                $files[] = $a->name.' (ΛΕΙΠΕΙ το αρχείο στον διακομιστή)';
                continue;
            }
            if ($stored === null) {
                continue;   // an ΑΔΑ without a file
            }
            $inZip = $this->unique('attachments/'.$etos.'/'.$num.'/'.basename($stored));
            $full = Storage::path($stored);
            if (! $zip->addFile($full, $inZip)) {
                throw new RuntimeException('Δεν προστέθηκε το συνημμένο '.$a->name.' του πρωτοκόλλου '.$num.'/'.$etos.'.');
            }
            $this->compression($zip, $inZip);
            $entries++;
            $stats['attachments']++;
            $stats['attachments_bytes'] += (int) @filesize($full);
            $files[] = $inZip;
        }

        return $files;
    }

    /** @var array<string, true> the entries of the archive being written */
    private array $used = [];

    /** @var array<int, true> the attachments already taken into the archive being written */
    private array $added = [];

    /**
     * Review of R6p: an entry name not used yet in this archive («name (2).ext» …): two files can share one (a deleted
     * protocol's number given again the same day); ZipArchive would replace the first and the check refuse the archive.
     */
    private function unique(string $name): string
    {
        $candidate = $name;
        $dot = strrpos(basename($name), '.');
        // Z41: compared as Windows compares names (capitals, Greek final ς, NFC: FileNames::windowsKey), where the zip is opened
        for ($i = 2; isset($this->used[\App\Support\FileNames::windowsKey($candidate)]); $i++) {
            $candidate = $dot === false ? "$name ($i)"
                : substr($name, 0, strlen($name) - strlen(basename($name)) + $dot)." ($i)".substr(basename($name), $dot);
        }
        $this->used[\App\Support\FileNames::windowsKey($candidate)] = true;

        return $candidate;
    }

    private static function column(string $label): int
    {
        return (int) array_search($label, array_keys(self::COLUMNS), true);
    }

    /** $ada plus the ΑΔΑ of $removed, each marked «(αφαιρέθηκε)» */
    private function withRemovedAda(string $ada, iterable $removed): string
    {
        $more = collect($removed)->pluck('ada')->filter()->map(fn ($x) => $x.' (αφαιρέθηκε)');

        return collect([$ada])->filter()->merge($more)->implode(', ');
    }

    /** @param list<string> $files */
    private function row(Protocol $p, string $state, $names, array $files): array
    {
        $row = [];
        foreach (self::COLUMNS as $field) {
            $row[] = match ($field) {
                ':state' => $state,
                ':handlers' => $this->assigned($p, 'd', $names),
                ':informed' => $this->assigned($p, 'e', $names),
                ':user' => (string) ($names[$p->user_id] ?? ''),
                ':ada' => $p->relationLoaded('attachments') ? $p->attachments->pluck('ada')->filter()->implode(', ') : '',
                ':files' => implode("\n", $files),
                'created_at', 'updated_at' => $p->{$field}?->format('d/m/Y H:i:s') ?? '',
                default => in_array($field, self::DATES, true) ? ($this->date($p->getAttributes()[$field] ?? null)) : (string) ($p->getAttributes()[$field] ?? ''),
            };
        }

        return $row;
    }

    private function assigned(Protocol $p, string $type, $names): string
    {
        if (! $p->relationLoaded('assignments')) {
            return '';
        }

        return $p->assignments->where('type', $type)->map(fn ($a) => $names[$a->user_id] ?? '#'.$a->user_id)->implode(', ');
    }

    private function date(mixed $raw): string
    {
        return is_string($raw) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m) ? "$m[3]/$m[2]/$m[1]" : (string) $raw;
    }

    private function compression(ZipArchive $zip, string $inZip): void
    {
        if (in_array(strtolower(pathinfo($inZip, PATHINFO_EXTENSION)), self::STORED, true)) {
            $zip->setCompressionName($inZip, ZipArchive::CM_STORE);
        }
    }

    /** The finished file opens as a consistent zip with every entry it should have */
    private function verify(string $file, int $entries): void
    {
        $check = new ZipArchive;
        if ($check->open($file, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Το αρχείο zip που γράφτηκε δεν διαβάζεται σωστά (γεμάτος ή χαλασμένος δίσκος;).');
        }
        $count = $check->numFiles;
        $check->close();
        if ($count !== $entries) {
            throw new RuntimeException("Το αρχείο zip έχει $count αντί για $entries αρχεία.");
        }
    }
}
