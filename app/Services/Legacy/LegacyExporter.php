<?php

namespace App\Services\Legacy;

use App\Support\Assignments;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * P02: the way back. Writes the whole database as one SQL file that the OLD version (XAMPP: PHP 8.1, MariaDB 10.4,
 * the code of 92eb910) can load and work with, with the latest data of the new version:
 *
 *  - protocols / attachments: the dates as whole numbers YYYYMMDD again (D04 in reverse); the old impossible dates that
 *    D04 kept aside in legacy_invalid_dates go back where the column is still empty;
 *  - protocols.diekperaiosi: the text «d14,e10» again, from protocol_assignments (R1a in reverse);
 *  - attachments in the trash: savedPath as the old code expects it (arxeio/…; it looks for the file at trash/…);
 *    those of protocols in the new trash are kept (the old code lists them in its trash, without a protocol);
 *  - configs: the settings the new version removed or moved to .env come back (the old value, else the old default);
 *    putStamp is 0 (the old version stamped into the file itself; the new one keeps the files clean, R4f).
 *    A13: gapCheckMonths in whole months when the checks' period is in days or weeks, gapCheckUnit = months.
 *    R1z: allowWriterUpdateProtocolTimeInMinutes in minutes when the edit time limit is in hours or days, its unit = minutes.
 *    R7c: defaultImapEmail is again the old account ('sch', 'gmail') the move turned into 'default' (legacyImapAccount).
 *  - S08: the role «Υπεύθυνος Πρωτοκόλλου» is not written (the old code knows four roles: its users could not open the
 *    form and had no home page); its users are written as Αναθέτων, the closest role the old code knows. A move
 *    forward again adds the role back (its migration), and an administrator gives it again.
 *
 * Everything else is written as it is, also the tables only the new version uses (history, notes, folder
 * suggestions, the protocol trash): the old version does not read them, and a later move forward again
 * (migrate:adopt-legacy + migrate, the same steps as the first move) keeps them. Not written: `migrations` (so
 * that adopt-legacy works on the way forward), protocol_assignments (rebuilt from the text on the way forward,
 * with the old version's changes) and legacy_invalid_dates (its values went back into their columns).
 *
 * The file is written by PHP, not by mysqldump: MySQL 8.4's dump carries /*!80016 …*\/ comments and collations that
 * MariaDB 10.4 does not know. It is read in one consistent snapshot (users may keep working) and written to a
 * temporary file that is renamed only when complete; its last line is «-- Export completed».
 *
 * The live database is only read.
 */
final class LegacyExporter
{
    /** never written (see above) */
    public const SKIP = ['migrations', 'protocol_assignments', 'legacy_invalid_dates'];

    /** written without rows (sign-in sessions, reset links, caches) */
    public const NO_ROWS = ['sessions', 'password_resets', 'password_reset_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    /** table => columns that are DATE now and were INT UNSIGNED YYYYMMDD in the old version */
    public const DATE_COLUMNS = [
        'protocols' => ['protocoldate', 'in_date', 'out_date', 'diekp_eos', 'diekp_date'],
        'attachments' => ['expires'],
    ];

    /** the old version's settings with the old seeder's defaults (written only when the row is missing) */
    public const OLD_SETTINGS = [
        'searchField1' => 'thema', 'searchField2' => 'in_arxi_ekdosis', 'searchField3' => 'ada',
        'showUserInfo' => '2', 'allowListValuesMatchingInput' => '1',
        'mysqldumpPath' => 'c:\xampp\mysql\bin\mysqldump.exe', 'maxRowsInXlsExport' => '5000', 'timeZone' => 'Europe/Athens',
    ];

    /** settings the new version replaced by a note (migration settings_moved_to_env): the old value is after this */
    private const MOVED_NOTE = 'Δεν χρησιμοποιείται πια: ορίζεται στο .env';
    private const MOVED_OLD = ' Παλιά τιμή: ';

    public const END_MARKER = '-- Export completed';

    private const BINARY_TYPES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob'];

    /** @var array<string, array<int, array<string, string>>> table => row id => column => old value */
    private array $invalidDates = [];

    /** @var array<int, string> protocol id => «d14,e10» */
    private array $assignments = [];

    /** @var array<int, true> */
    private array $protocolIds = [];

    /** S08: the id of «Υπεύθυνος Πρωτοκόλλου» (null: none) and of Αναθέτων, written for its users */
    private ?int $managerRoleId = null;
    private ?int $assignerRoleId = null;

    /** @var array<string, int> what the export did besides copying (for the operator) */
    private array $notes = [];

    /**
     * @param callable(string $table, int $rows):void|null $progress called after each table
     * @return array{tables: array<string,int>, notes: array<string,int>}
     */
    public function export(string $path, ?callable $progress = null): array
    {
        $tmp = $path.'.part';
        $out = @fopen($tmp, 'wb');
        if ($out === false) {
            throw new RuntimeException("Cannot write $tmp");
        }
        $pdo = DB::connection()->getPdo();
        $zone = DB::selectOne('SELECT @@session.time_zone AS z')->z;
        $tables = [];
        $this->notes = ['protocols_assignments_text' => 0, 'invalid_dates_back' => 0, 'trash_paths' => 0,
            'attachments_of_trashed_protocols' => 0, 'settings_back' => 0, 'managers_as_assigners' => 0,
            'emails_waiting' => \App\Services\Mail\InboxMoves::countOpen(),
            'receipts_waiting' => \App\Services\Mail\ReceiptRetries::countWaiting(),
            'forwards_waiting' => \App\Services\Forwarding\Outbox::waiting()['forwards']];

        try {
            DB::statement("SET time_zone = '+00:00'");   // timestamps as stored, like mysqldump
            DB::unprepared('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $this->prepare();

            fwrite($out, $this->header());
            foreach ($this->tables() as $table) {
                fwrite($out, "\n-- ".$table."\n".$this->createTable($table).";\n");
                $tables[$table] = in_array($table, self::NO_ROWS, true) ? 0 : $this->writeRows($out, $pdo, $table);
                if ($table === 'configs') {
                    fwrite($out, $this->missingSettingsSql($pdo));
                }
                if ($progress) {
                    $progress($table, $tables[$table]);
                }
            }
            fwrite($out, "\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n".self::END_MARKER.' '.now()->format('Y-m-d H:i:s')."\n");
            DB::unprepared('COMMIT');
        } catch (\Throwable $e) {
            DB::unprepared('ROLLBACK');
            fclose($out);
            @unlink($tmp);
            throw $e;
        } finally {
            DB::statement('SET time_zone = ?', [$zone]);
        }

        fclose($out);
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Cannot rename $tmp to $path");
        }
        // R5zl: the office may send them by hand from the old version: never by itself after a return
        \App\Services\Mail\ReceiptRetries::forgetPermits();
        \App\Services\Forwarding\Outbox::forgetPermits();   // FR04

        return ['tables' => $tables, 'notes' => $this->notes];
    }

    /** @return list<string> the base tables to write, in name order */
    public function tables(): array
    {
        $names = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_TYPE', 'BASE TABLE')->orderBy('TABLE_NAME')->pluck('TABLE_NAME')->all();

        return array_values(array_filter($names, fn ($t) => ! in_array($t, self::SKIP, true)));
    }

    /** The CREATE TABLE of the live table, in the old version's shape and in words MariaDB 10.4 knows. */
    public function createTable(string $table): string
    {
        $ddl = (string) array_values((array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`'))[1];

        return 'DROP TABLE IF EXISTS `'.str_replace('`', '``', $table)."`;\n".self::legacyDdl($table, $ddl);
    }

    /** Pure: the DDL changes (tested on their own). */
    public static function legacyDdl(string $table, string $ddl): string
    {
        $ddl = preg_replace('~/\*!\d+\s.*?\*/~s', '', $ddl);                       // MySQL-only version comments
        $ddl = preg_replace('/\butf8mb4_0900_\w+/', 'utf8mb4_unicode_ci', $ddl);   // MySQL 8 collations
        $ddl = preg_replace("/\s+DEFAULT ENCRYPTION='[NY]'/", '', $ddl);
        foreach (self::DATE_COLUMNS[$table] ?? [] as $column) {
            $ddl = preg_replace('/^(\s*`'.$column.'`) date\b/m', '$1 int unsigned', $ddl);
        }
        if ($table === 'protocols' && ! str_contains($ddl, '`diekperaiosi`')) {
            $ddl = preg_replace('/^(\s*`in_paraliptis`[^\n]*,)$/m', "$1\n  `diekperaiosi` text DEFAULT NULL,", $ddl, 1, $count);
            if ($count !== 1) {
                throw new RuntimeException('protocols: column in_paraliptis not found; cannot place diekperaiosi');
            }
        }

        return rtrim($ddl);
    }

    private function prepare(): void
    {
        $this->invalidDates = [];
        if (DB::getSchemaBuilder()->hasTable('legacy_invalid_dates')) {
            foreach (DB::table('legacy_invalid_dates')->orderBy('id')->get() as $row) {
                if (ctype_digit((string) $row->old_value)) {
                    $this->invalidDates[$row->table_name][(int) $row->row_id][$row->column_name] = (string) $row->old_value;
                }
            }
        }
        $this->assignments = [];
        if (DB::getSchemaBuilder()->hasTable('protocol_assignments')) {
            $rows = DB::table('protocol_assignments')->select(['protocol_id', 'user_id', 'type'])->get()->groupBy('protocol_id');
            foreach ($rows as $id => $group) {
                $this->assignments[(int) $id] = Assignments::asText($group->map(fn ($r) => ['user_id' => $r->user_id, 'type' => $r->type]));
            }
        }
        $manager = DB::table('roles')->where('role', \App\Support\Roles::MANAGER)->value('id');
        $assigner = DB::table('roles')->where('role', \App\Support\Roles::ASSIGNER)->value('id');
        $this->managerRoleId = $manager === null ? null : (int) $manager;
        $this->assignerRoleId = $assigner === null ? null : (int) $assigner;
        $this->protocolIds = array_fill_keys(DB::table('protocols')->pluck('id')->map(fn ($id) => (int) $id)->all(), true);
    }

    private function header(): string
    {
        return '-- Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: the database for the OLD version (XAMPP, MariaDB 10.4), written by legacy:export'."\n"
            .'-- on '.now()->format('Y-m-d H:i:s').' from the database `'.DB::getDatabaseName()."`. It replaces the tables it names.\n"
            ."SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n"
            ."SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n";
    }

    /** @param resource $out */
    private function writeRows($out, \PDO $pdo, string $table): int
    {
        $columns = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)->orderBy('ORDINAL_POSITION')->get(['COLUMN_NAME', 'DATA_TYPE']);
        $names = $columns->pluck('COLUMN_NAME')->all();
        $binary = $columns->filter(fn ($c) => in_array(strtolower($c->DATA_TYPE), self::BINARY_TYPES, true))->pluck('COLUMN_NAME')->all();
        $extra = $table === 'protocols' ? ['diekperaiosi'] : [];
        $head = 'INSERT INTO `'.$table.'` (`'.implode('`, `', array_merge($names, $extra)).'`) VALUES';

        $written = 0;
        $batch = [];
        $flush = function () use (&$batch, $out, $head) {
            if ($batch) {
                fwrite($out, $head."\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        };
        $emit = function (array $row) use (&$batch, &$written, $flush, $pdo, $table, $names, $binary) {
            $row = $this->transform($table, $row);
            if ($row === null) {
                return;
            }
            $values = [];
            foreach (array_keys($row) as $name) {
                $v = $row[$name];
                $values[] = match (true) {
                    $v === null => 'NULL',
                    in_array($name, $binary, true) => $v === '' ? "''" : '0x'.bin2hex((string) $v),
                    is_int($v) => (string) $v,
                    default => $pdo->quote((string) $v),
                };
            }
            $batch[] = '('.implode(', ', $values).')';
            $written++;
            if (count($batch) >= 200) {
                $flush();
            }
        };

        $query = DB::table($table)->select($names);
        if (in_array('id', $names, true)) {
            $query->orderBy('id')->chunkById(1000, function ($rows) use ($emit) {
                foreach ($rows as $row) {
                    $emit((array) $row);
                }
            });
        } else {
            foreach ($query->get() as $row) {
                $emit((array) $row);
            }
        }
        $flush();

        return $written;
    }

    /**
     * One row in the old shape, or null to leave it out. Pure apart from the maps prepare() reads.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public function transform(string $table, array $row): ?array
    {
        foreach (self::DATE_COLUMNS[$table] ?? [] as $column) {
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $value = $row[$column];
            if ($value === null && isset($this->invalidDates[$table][(int) $row['id']][$column])) {
                $row[$column] = (int) $this->invalidDates[$table][(int) $row['id']][$column];
                $this->notes['invalid_dates_back']++;
            } elseif ($value !== null) {
                $row[$column] = (int) preg_replace('/\D/', '', substr((string) $value, 0, 10));
            }
        }

        if ($table === 'protocols') {
            $text = $this->assignments[(int) $row['id']] ?? '';
            if ($text !== '') {
                $this->notes['protocols_assignments_text']++;
            }
            $row['diekperaiosi'] = $text;
        }

        if ($table === 'attachments') {
            if (! isset($this->protocolIds[(int) $row['protocol_id']])) {
                // its protocol is in the new trash: kept, so that a move forward again can still restore it with its
                // files. The old code shows it only in its own trash list, which reads the protocol null-safely.
                $this->notes['attachments_of_trashed_protocols']++;
            }
            $path = (string) ($row['savedPath'] ?? '');
            if ($row['deleted_at'] !== null && str_starts_with($path, 'trash/')) {
                // the old code finds a trashed file at str_replace('arxeio', 'trash', savedPath)
                $row['savedPath'] = 'arxeio/'.substr($path, strlen('trash/'));
                $this->notes['trash_paths']++;
            }
        }

        if ($table === 'configs') {
            $row['value'] = $this->legacySetting((string) $row['key'], $row['value']);
        }

        if ($this->managerRoleId !== null) {
            if ($table === 'roles' && (int) $row['id'] === $this->managerRoleId) {
                return null;   // S08: the old code does not know it
            }
            if ($table === 'users' && (int) $row['role_id'] === $this->managerRoleId) {
                $row['role_id'] = $this->assignerRoleId;
                $this->notes['managers_as_assigners']++;
            }
        }

        return $row;
    }

    private function legacySetting(string $key, mixed $value): mixed
    {
        if ($key === 'putStamp') {
            return '0';
        }
        // A13: the old version reads gapCheckMonths as months; a period in days or weeks goes back in whole months, and
        // the unit with it (review of A13: after the way forward again, «3» with «weeks» would be 3 weeks, not 3 months)
        if ($key === 'gapCheckMonths' && ctype_digit((string) $value)) {
            $unit = (string) DB::table('configs')->where('key', 'gapCheckUnit')->value('value');

            return (string) \App\Services\Integrity\CheckPeriod::asMonths((int) $value, $unit);
        }
        if ($key === 'gapCheckUnit') {
            return 'months';
        }
        // R1z: the old version reads the edit time limit as minutes; hours or days go back as minutes, the unit with it
        if ($key === 'allowWriterUpdateProtocolTimeInMinutes' && ctype_digit((string) $value)) {
            $unit = (string) DB::table('configs')->where('key', 'allowWriterUpdateProtocolTimeUnit')->value('value');

            return (string) \App\Services\Protocols\EditTimeLimit::toMinutes((int) $value, $unit);
        }
        if ($key === 'allowWriterUpdateProtocolTimeUnit') {
            return 'minutes';
        }
        // R7c: the account the old version had in its config/imap.php ('sch', 'gmail'), which the move named 'default'
        if ($key === 'defaultImapEmail' && (string) $value === 'default') {
            $old = (string) DB::table('configs')->where('key', 'legacyImapAccount')->value('value');
            if (in_array($old, ['gmail', 'sch'], true)) {
                $this->notes['settings_back']++;

                return $old;
            }
        }
        $text = (string) $value;
        if (array_key_exists($key, self::OLD_SETTINGS) && str_starts_with($text, self::MOVED_NOTE)) {
            $this->notes['settings_back']++;
            $at = strpos($text, self::MOVED_OLD);

            return $at === false ? self::OLD_SETTINGS[$key] : substr($text, $at + strlen(self::MOVED_OLD));
        }

        return $value;
    }

    /** INSERTs for the old settings that have no row (appended after configs' rows). */
    public function missingSettingsSql(\PDO $pdo): string
    {
        $have = DB::table('configs')->pluck('key')->all();
        $now = now()->format('Y-m-d H:i:s');
        $rows = [];
        foreach (self::OLD_SETTINGS as $key => $value) {
            if (! in_array($key, $have, true)) {
                $rows[] = '('.$pdo->quote($key).', '.$pdo->quote($value).", '$now', '$now')";
                $this->notes['settings_back']++;
            }
        }

        return $rows ? "INSERT INTO `configs` (`key`, `value`, `created_at`, `updated_at`) VALUES\n".implode(",\n", $rows).";\n" : '';
    }
}
