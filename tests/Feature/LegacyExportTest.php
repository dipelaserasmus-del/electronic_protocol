<?php

namespace Tests\Feature;

use App\Services\Legacy\LegacyExporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * P02: the way back. legacy:export writes the database in the old version's shape; the old version works on it;
 * moving forward again (migrate:adopt-legacy + migrate, the steps of the first move) keeps the old version's changes
 * and the tables only the new version has.
 *
 * The file is loaded with the mysql client, as the operator does (and as phpMyAdmin would). Schema changes cannot be
 * rolled back in a transaction: no RefreshDatabase; the test leaves the database migrated and removes its rows.
 */
class LegacyExportTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('migrations') || ! Schema::hasTable('roles')) {
            $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->file = storage_path('framework/testing/p02-legacy-export.sql');
        @mkdir(dirname($this->file), 0777, true);
        @unlink($this->file);
    }

    protected function tearDown(): void
    {
        if (! Schema::hasTable('migrations')) {   // a failure half-way: leave a usable database for the next tests
            $this->artisan('migrate:adopt-legacy');
            $this->artisan('migrate', ['--force' => true]);
        }
        DB::table('protocols')->where('protocolnum', '>=', 990200)->where('protocolnum', '<', 990300)->delete();
        DB::table('attachments')->where('name', 'like', 'P02-%')->delete();
        DB::table('users')->where('username', 'like', 'p02-%')->delete();
        DB::table('audit_log')->where('action', 'p02-test')->delete();
        if (Schema::hasTable('legacy_invalid_dates')) {
            DB::table('legacy_invalid_dates')->delete();
        }
        DB::table('configs')->where('key', 'timeZone')->delete();
        DB::table('configs')->whereIn('key', ['gapCheckMonths', 'gapCheckUnit'])->delete();   // A13: the next tests' period
        DB::table('configs')->whereIn('key', ['allowWriterUpdateProtocolTimeInMinutes', 'allowWriterUpdateProtocolTimeUnit'])->delete();   // R1z
        DB::table('configs')->whereIn('key', ['searchField1', 'searchField2', 'searchField3', 'showUserInfo', 'allowListValuesMatchingInput'])->delete();
        DB::table('configs')->whereIn('key', ['defaultImapEmail', 'legacyImapAccount'])->delete();   // R7c
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_the_ddl_is_made_readable_for_mariadb_and_old_in_shape(): void
    {
        $ddl = "CREATE TABLE `protocols` (\n  `id` int unsigned NOT NULL AUTO_INCREMENT,\n  `protocoldate` date NOT NULL,\n"
            ."  `in_paraliptis` varchar(255) COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,\n  `in_date` date DEFAULT NULL,\n"
            ."  PRIMARY KEY (`id`)\n) ENGINE=InnoDB /*!80016 DEFAULT ENCRYPTION='N' */ DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci";
        $out = LegacyExporter::legacyDdl('protocols', $ddl);

        $this->assertStringNotContainsString('/*!', $out);
        $this->assertStringNotContainsString('0900', $out);
        $this->assertStringContainsString('`protocoldate` int unsigned NOT NULL', $out);
        $this->assertStringContainsString('`in_date` int unsigned DEFAULT NULL', $out);
        $this->assertMatchesRegularExpression('/`in_paraliptis`[^\n]*,\n  `diekperaiosi` text DEFAULT NULL,\n  `in_date`/', $out);
        $this->assertStringContainsString('`expires` int unsigned', LegacyExporter::legacyDdl('attachments', "  `expires` date DEFAULT NULL,\n"));
        $this->assertSame('  `day` date NOT NULL', LegacyExporter::legacyDdl('folder_suggest_days', '  `day` date NOT NULL'), 'other dates stay dates');
    }

    public function test_the_way_back_and_forward_again_keeps_every_change(): void
    {
        [$u1, $u2] = $this->users();
        $a = $this->protocol(990201, ['in_date' => '2026-11-28', 'thema' => str_repeat('Μακρύ θέμα 😀 ', 30)]);
        DB::table('protocol_assignments')->insert([
            ['protocol_id' => $a, 'user_id' => $u2, 'type' => 'e'], ['protocol_id' => $a, 'user_id' => $u1, 'type' => 'd'],
        ]);
        $b = $this->protocol(990202, ['in_date' => null]);
        DB::table('legacy_invalid_dates')->insert(['table_name' => 'protocols', 'row_id' => $b, 'column_name' => 'in_date', 'old_value' => '20261399']);
        $live = DB::table('attachments')->insertGetId(['protocol_id' => $a, 'name' => 'P02-live.pdf', 'savedPath' => 'arxeio/Φ.1/P02-live.pdf', 'expires' => '2031-12-31']);
        $trashed = DB::table('attachments')->insertGetId(['protocol_id' => $a, 'name' => 'P02-trashed.pdf', 'savedPath' => 'trash/Φ.1/P02-trashed (2).pdf',
            'trashed_from' => 'arxeio/Φ.1/P02-trashed.pdf', 'deleted_at' => '2026-11-30 10:00:00']);
        $ofTrashed = DB::table('attachments')->insertGetId(['protocol_id' => 99999999, 'name' => 'P02-of-a-trashed-protocol.pdf',
            'savedPath' => 'trash/Φ.2/P02-of-a-trashed-protocol.pdf', 'deleted_at' => now()]);
        DB::table('configs')->updateOrInsert(['key' => 'timeZone'], ['value' => 'Δεν χρησιμοποιείται πια: ορίζεται στο .env ως APP_TIMEZONE (δείτε το .env.example). Παλιά τιμή: Europe/Nicosia']);
        DB::table('configs')->updateOrInsert(['key' => 'putStamp'], ['value' => '1']);
        DB::table('configs')->updateOrInsert(['key' => 'gapCheckMonths'], ['value' => '10']);   // A13: 10 weeks
        DB::table('configs')->updateOrInsert(['key' => 'gapCheckUnit'], ['value' => 'weeks']);
        DB::table('configs')->updateOrInsert(['key' => 'allowWriterUpdateProtocolTimeInMinutes'], ['value' => '2']);   // R1z: 2 hours
        DB::table('configs')->updateOrInsert(['key' => 'allowWriterUpdateProtocolTimeUnit'], ['value' => 'hours']);
        // R7c: the old server's account 'sch' (its server and password in its own config/imap.php), 'default' since the move
        DB::table('configs')->updateOrInsert(['key' => 'defaultImapEmail'], ['value' => 'default']);
        DB::table('configs')->updateOrInsert(['key' => 'legacyImapAccount'], ['value' => 'sch']);
        DB::table('audit_log')->insert(['action' => 'p02-test', 'protocol_id' => $a]);
        // S08: a Υπεύθυνος Πρωτοκόλλου, a role the old code does not know
        $managerRole = (int) DB::table('roles')->where('role', 'Υπεύθυνος Πρωτοκόλλου')->value('id');
        $assignerRole = (int) DB::table('roles')->where('role', 'Αναθέτων')->value('id');
        $this->assertGreaterThan(0, $managerRole, 'the role is there after migrate');
        $manager = DB::table('users')->insertGetId(['name' => 'p02-manager', 'username' => 'p02-manager', 'email' => 'p02-manager@example.test',
            'password' => bcrypt('password'), 'role_id' => $managerRole, 'active' => 1]);

        $this->artisan('legacy:export', ['file' => $this->file])->assertSuccessful();
        $sql = (string) file_get_contents($this->file);
        $this->assertStringStartsWith(LegacyExporter::END_MARKER, trim((string) strrchr(rtrim($sql), "\n")), 'complete file');
        $this->assertStringNotContainsString('/*!', $sql, 'nothing MariaDB 10.4 would misread');
        $this->artisan('legacy:export', ['file' => $this->file])->assertFailed();   // never overwrites without --force

        // ---- the old server: an empty database, the file loaded with the mysql client ----
        Schema::dropAllTables();
        $this->load($this->file);

        $this->assertFalse(Schema::hasTable('migrations'), 'no migration records: the way forward adopts the tables again');
        $this->assertFalse(Schema::hasTable('protocol_assignments'));
        $this->assertFalse(Schema::hasTable('legacy_invalid_dates'));
        $this->assertTrue(Schema::hasTable('audit_log'), 'the new version\'s tables are kept for the way forward');
        $this->assertSame('int', Schema::getColumnType('protocols', 'protocoldate'));
        $this->assertSame('int', Schema::getColumnType('attachments', 'expires'));
        $pa = DB::table('protocols')->find($a);
        $this->assertSame(20261201, (int) $pa->protocoldate);
        $this->assertSame(20261128, (int) $pa->in_date);
        $this->assertSame('d'.$u1.',e'.$u2, $pa->diekperaiosi, 'the text form of the old version');
        $this->assertSame(str_repeat('Μακρύ θέμα 😀 ', 30), $pa->thema, 'long text and emoji kept');
        $this->assertSame(20261399, (int) DB::table('protocols')->where('id', $b)->value('in_date'), 'the old impossible date is back');
        $this->assertSame('', DB::table('protocols')->where('id', $b)->value('diekperaiosi'));
        $this->assertSame(20311231, (int) DB::table('attachments')->where('id', $live)->value('expires'));
        $this->assertSame('arxeio/Φ.1/P02-trashed (2).pdf', DB::table('attachments')->where('id', $trashed)->value('savedPath'),
            'the old code finds it at str_replace(arxeio, trash)');
        $this->assertSame('arxeio/Φ.2/P02-of-a-trashed-protocol.pdf', DB::table('attachments')->where('id', $ofTrashed)->value('savedPath'),
            'kept for the new trash\'s restore after a move forward again');
        $this->assertSame('Europe/Nicosia', DB::table('configs')->where('key', 'timeZone')->value('value'));
        $this->assertSame('thema', DB::table('configs')->where('key', 'searchField1')->value('value'), 'removed setting back');
        $this->assertSame('0', DB::table('configs')->where('key', 'putStamp')->value('value'));
        $this->assertSame('3', DB::table('configs')->where('key', 'gapCheckMonths')->value('value'), 'A13: 10 weeks read as months by the old version: 3');
        $this->assertSame('months', DB::table('configs')->where('key', 'gapCheckUnit')->value('value'), 'review of A13: the unit goes with it');
        $this->assertSame('120', DB::table('configs')->where('key', 'allowWriterUpdateProtocolTimeInMinutes')->value('value'), 'R1z: 2 hours read as minutes by the old version');
        $this->assertSame('minutes', DB::table('configs')->where('key', 'allowWriterUpdateProtocolTimeUnit')->value('value'), 'R1z: the unit goes with it');
        $this->assertSame('sch', DB::table('configs')->where('key', 'defaultImapEmail')->value('value'), 'R7c: the old code opens its own account again');
        $this->assertFalse(DB::table('roles')->where('role', 'Υπεύθυνος Πρωτοκόλλου')->exists(), 'S08: the old code knows four roles');
        $this->assertSame($assignerRole, (int) DB::table('users')->where('id', $manager)->value('role_id'), 'S08: written as Αναθέτων');
        $this->assertSame(4, DB::table('roles')->count());

        // ---- the old version works: a change of assignment, a new protocol, both in its own form ----
        DB::table('protocols')->where('id', $a)->update(['diekperaiosi' => 'd'.$u1]);
        $c = DB::table('protocols')->insertGetId(['user_id' => $u1, 'protocolnum' => 990203, 'protocoldate' => 20261202, 'etos' => 2026,
            'thema' => 'P02 στην παλιά έκδοση', 'in_date' => 20261201, 'diekperaiosi' => 'd'.$u2.',']);

        // ---- forward again: the steps of the first move ----
        $this->artisan('migrate:adopt-legacy')->assertSuccessful();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertSame('date', Schema::getColumnType('protocols', 'protocoldate'));
        $this->assertFalse(Schema::hasColumn('protocols', 'diekperaiosi'));
        $this->assertSame(['d'.$u1], $this->assignments($a), 'the old version\'s removal of an assignment is kept');
        $this->assertSame(['d'.$u2], $this->assignments($c), 'a protocol of the old version keeps its assignment');
        $this->assertSame('2026-12-02', DB::table('protocols')->where('id', $c)->value('protocoldate'));
        $this->assertNull(DB::table('protocols')->where('id', $b)->value('in_date'));
        $this->assertSame(1, DB::table('legacy_invalid_dates')->where('row_id', $b)->count(), 'kept aside once again, once');
        $this->assertSame('2031-12-31', DB::table('attachments')->where('id', $live)->value('expires'));
        $this->assertNotNull(DB::table('attachments')->where('id', $ofTrashed)->value('deleted_at'), 'still in the trash');
        $this->assertTrue(DB::table('audit_log')->where('action', 'p02-test')->exists(), 'history kept through the round trip');
        $this->assertStringStartsWith('Δεν χρησιμοποιείται πια', (string) DB::table('configs')->where('key', 'timeZone')->value('value'));
        $this->assertFalse(DB::table('configs')->where('key', 'searchField1')->exists());
        $this->assertSame([], $this->pendingMigrations(), 'the schema is the current one');
        $this->assertSame(1, DB::table('roles')->where('role', 'Υπεύθυνος Πρωτοκόλλου')->count(), 'S08: the role is back, once');
        $this->assertSame('default', DB::table('configs')->where('key', 'defaultImapEmail')->value('value'), 'R7c: the .env account again');
        $this->assertSame($assignerRole, (int) DB::table('users')->where('id', $manager)->value('role_id'), 'S08: the administrator gives it again');
    }

    /** @return array{int, int} */
    private function users(): array
    {
        $make = fn (string $name) => DB::table('users')->insertGetId(['name' => $name, 'username' => $name, 'email' => "$name@example.test",
            'password' => bcrypt('password'), 'role_id' => 3, 'active' => 1]);

        return [$make('p02-one'), $make('p02-two')];
    }

    private function protocol(int $num, array $fields): int
    {
        return DB::table('protocols')->insertGetId($fields + ['user_id' => 1, 'protocolnum' => $num, 'protocoldate' => '2026-12-01',
            'etos' => 2026, 'thema' => "P02 $num"]);
    }

    /** @return list<string> */
    private function assignments(int $protocolId): array
    {
        return DB::table('protocol_assignments')->where('protocol_id', $protocolId)->orderBy('type')->orderBy('user_id')
            ->get()->map(fn ($r) => $r->type.$r->user_id)->all();
    }

    /** @return list<string> */
    private function pendingMigrations(): array
    {
        $ran = DB::table('migrations')->pluck('migration')->all();
        $files = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')));

        return array_values(array_diff($files, $ran));
    }

    private function load(string $file): void
    {
        $c = config('database.connections.'.config('database.default'));
        $process = new Process(['mysql', '-h', $c['host'], '-P', (string) $c['port'], '-u', $c['username'],
            '--default-character-set=utf8mb4', $c['database']], null, ['MYSQL_PWD' => $c['password']], fopen($file, 'rb'), 120);
        $process->run();
        $this->assertTrue($process->isSuccessful(), 'mysql could not load the file: '.$process->getErrorOutput());
    }
}
