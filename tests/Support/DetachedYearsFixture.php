<?php

namespace Tests\Support;

use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Protocols\ProtocolTrash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * AR01c: an invented old year (2019) and an open one (2025) with everything a year holds: protocols, assignments, files
 * live and in the trash, a deleted protocol with its files, history, a date set aside by D04; and a minimal year package
 * of 2019 in a temporary archive folder (only what DetachedYears reads: manifest.json with each file's SHA-256).
 */
trait DetachedYearsFixture
{
    protected string $archiveRoot;

    protected function useArchive(): void
    {
        $this->archiveRoot = sys_get_temp_dir().'/ar01c-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->archiveRoot);
        config(['archive.root' => $this->archiveRoot]);
    }

    protected function dropArchive(): void
    {
        if (isset($this->archiveRoot)) {
            File::deleteDirectory($this->archiveRoot);
        }
    }

    protected function file(?Protocol $p, string $path, string $content, array $more = []): Attachment
    {
        Storage::put($path, $content);

        return Attachment::create(['protocol_id' => $p?->id ?? 0, 'name' => basename($path), 'savedPath' => $path, 'mimeType' => 'application/pdf'] + $more);
    }

    /**
     * @return array{p19: list<Protocol>, p25: list<Protocol>, admin: User, deleted19: int}
     */
    protected function twoYears(): array
    {
        $admin = User::where('username', 'fixture-admin')->first() ?? User::factory()->admin()->create(['username' => 'fixture-admin']);
        $writer = User::factory()->writer()->create();
        $p19 = [];
        $p25 = [];
        foreach ([1, 2, 3] as $n) {
            $p19[] = Protocol::factory()->create(['etos' => 2019, 'protocolnum' => $n, 'protocoldate' => '2019-02-0'.$n,
                'thema' => 'Παλαιό θέμα '.$n, 'fakelos' => 'Φ.1', 'user_id' => $writer->id]);
            $p25[] = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => $n, 'protocoldate' => '2025-02-0'.$n,
                'thema' => 'Νέο θέμα '.$n, 'fakelos' => 'Φ.1', 'user_id' => $writer->id]);
        }
        ProtocolAssignment::create(['protocol_id' => $p19[0]->id, 'user_id' => $writer->id, 'type' => 'd']);
        ProtocolAssignment::create(['protocol_id' => $p25[0]->id, 'user_id' => $writer->id, 'type' => 'd']);
        $this->file($p19[0], 'arxeio/Φ.1/2019-1.pdf', 'content of 2019-1');
        $this->file($p19[1], 'arxeio/Φ.1/2019-2.pdf', 'content of 2019-2')->delete();   // in the trash, on its own
        $this->file($p19[2], 'arxeio/Φ.1/2019-3.pdf', 'content of 2019-3');
        $this->file($p25[0], 'arxeio/Φ.1/2025-1.pdf', 'content of 2025-1');
        $this->file($p25[1], 'arxeio/Φ.1/2025-2.pdf', 'content of 2019-1');   // the same content as a 2019 file
        $this->file($p25[2], 'arxeio/Φ.1/2025-3.pdf', 'content of 2025-3')->delete();
        $this->file(null, 'arxeio/no-protocol.pdf', 'a file of no protocol');
        $this->actingAs($admin);
        app(ProtocolTrash::class)->trash($admin, $p19[2]);   // a deleted protocol of 2019, with its file
        if (\Illuminate\Support\Facades\Schema::hasTable('legacy_invalid_dates')) {
            DB::table('legacy_invalid_dates')->insert([
                ['table_name' => 'protocols', 'row_id' => $p19[0]->id, 'column_name' => 'in_date', 'old_value' => '20190231'],
                ['table_name' => 'protocols', 'row_id' => $p25[0]->id, 'column_name' => 'in_date', 'old_value' => '20250231'],
            ]);
        }
        \App\Services\Audit\AuditLog::record('login', 'user', $admin->id, null);   // an entry of no protocol

        return ['p19' => $p19, 'p25' => $p25, 'admin' => $admin, 'deleted19' => (int) $p19[2]->id];
    }

    /** A year package of $year in the archive folder: manifest.json listing the year's files as they are now */
    protected function package(int $year): string
    {
        $dir = $this->archiveRoot.'/'.$year;
        File::ensureDirectoryExists($dir);
        $files = [];
        $ids = DB::table('protocols')->where('etos', $year)->pluck('id')->merge(DB::table('trashed_protocols')->where('etos', $year)->pluck('protocol_id'));
        foreach (Attachment::withTrashed()->whereIn('protocol_id', $ids)->orderBy('id')->get() as $i => $a) {
            $stored = $a->storedFilePath();
            if ($stored !== null) {
                $files[] = ['path' => 'files/'.($i + 1).'.pdf', 'size' => Storage::size($stored), 'sha256' => hash('sha256', Storage::get($stored)), 'attachment' => $i + 1, 'number' => null];
            }
        }
        file_put_contents($dir.'/manifest.json', json_encode(['format' => 1, 'kind' => 'year-package', 'year' => $year, 'files' => $files]));

        return hash_file('sha256', $dir.'/manifest.json');
    }

    /** The year put in a state (AR01b's steps do it later), with its package and digest when it has one */
    protected function detach(int $year, string $state = DetachedYear::LOCKED, array $values = []): void
    {
        $sha = isset($this->archiveRoot) ? $this->package($year) : null;
        DetachedYears::forceState($year, $state, $values + ['package_manifest_sha256' => $sha, 'digest' => DetachedYears::digest($year),
            'package_directory' => $this->archiveRoot ?? null]
            + ($state === DetachedYear::REMOVED ? ['removed_at' => now(), 'removal_started_at' => now()] : []));
    }

    /** Per-table checksums of every row, optionally only of rows not of $year (by protocol id) */
    protected function rowsChecksum(array $tables = ['protocols', 'protocol_assignments', 'attachments', 'trashed_protocols', 'audit_log', 'users', 'keepvalues']): array
    {
        $out = [];
        foreach ($tables as $t) {
            $out[$t] = md5(json_encode(DB::table($t)->orderBy('id')->get()));
        }

        return $out;
    }
}
