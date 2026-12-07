<?php

namespace Tests\Feature;

use App\Services\Archive\PackageChecker;
use App\Services\Archive\PackageFormat;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\Support\YearPackageSample;
use Tests\TestCase;

/**
 * AR00 (owner, 2026-12-07): the year package, format 1 — the contract between ΘΗΣΕΑΣ and ΑΡΙΑΔΝΗ
 * (docs/ARCHIVE-PACKAGE.md). A package opens with no application; the checker proves it whole before anything is
 * removed from the application, and catches every kind of damage: a changed, missing or extra file, a manifest that
 * does not match, an unknown format, a database left open.
 */
class YearPackageFormatTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ar00-'.bin2hex(random_bytes(4)).'/2019';
        YearPackageSample::write($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->dir));
        parent::tearDown();
    }

    private function problems(bool $full = true): array
    {
        return (new PackageChecker)->check($this->dir, $full)['problems'];
    }

    private function manifest(callable $change): void
    {
        $m = json_decode(file_get_contents("$this->dir/manifest.json"), true);
        $change($m);
        file_put_contents("$this->dir/manifest.json", json_encode($m, JSON_UNESCAPED_UNICODE));
        YearPackageSample::writeSums($this->dir);
    }

    public function test_the_sample_package_is_whole(): void
    {
        $this->assertSame([], $this->problems());
        $this->assertSame([], $this->problems(false));
        $this->artisan('archive:check', ['path' => $this->dir])
            ->expectsOutputToContain('✓ Έτος 2019: 3 πρωτόκολλα, 4 αρχεία')
            ->assertSuccessful();
    }

    public function test_sha256sums_is_readable_by_sha256sum_itself(): void
    {
        if (! is_executable('/usr/bin/sha256sum')) {
            $this->markTestSkipped('sha256sum is not installed here');
        }
        exec('cd '.escapeshellarg($this->dir).' && sha256sum --quiet -c SHA256SUMS 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    public function test_a_changed_file_is_found_by_the_full_check_only(): void
    {
        $file = glob("$this->dir/files/2019-03/00004/*Απόφαση.pdf")[0];
        file_put_contents($file, strrev(file_get_contents($file)));   // same size, other bytes

        $this->assertSame([], $this->problems(false));
        $this->assertStringContainsString('άλλαξε ή χάλασε', implode("\n", $this->problems()));
        $this->artisan('archive:check', ['path' => $this->dir])->expectsOutputToContain('✗')->assertFailed();
    }

    public function test_a_file_cut_short_is_found_also_by_the_quick_check(): void
    {
        $file = glob("$this->dir/files/2019-03/00004/*Απόφαση.pdf")[0];
        file_put_contents($file, '');   // review of AR00: a copy that stopped half-way

        $this->assertStringContainsString('έχει άλλο μέγεθος από το manifest', implode("\n", $this->problems(false)));
    }

    public function test_a_symlink_is_never_part_of_a_package(): void
    {
        // review of AR00: a link to a file outside the package passed even the full check
        $file = glob("$this->dir/files/2019-03/00004/*Απόφαση.pdf")[0];
        $outside = dirname($this->dir).'/outside.pdf';
        rename($file, $outside);
        symlink($outside, $file);

        $problems = implode("\n", $this->problems());
        $this->assertStringContainsString('είναι σύνδεσμος (symlink)', $problems);
        $this->assertStringContainsString('είναι σύνδεσμος (symlink)', implode("\n", $this->problems(false)));
    }

    public function test_the_manifest_s_objects_may_list_their_fields_in_any_order(): void
    {
        // review of AR00: the same values in another order are the same manifest
        $this->manifest(function (&$m) {
            $m['numbers'] = ['missing' => $m['numbers']['missing'], 'last' => $m['numbers']['last'], 'first' => $m['numbers']['first']];
            $m['dates'] = ['last' => $m['dates']['last'], 'first' => $m['dates']['first']];
            $m['counts'] = array_reverse($m['counts'], true);
        });

        $this->assertSame([], $this->problems());
    }

    public function test_a_missing_or_an_extra_file_is_found(): void
    {
        unlink(glob("$this->dir/files/2019-01/00001/*")[0]);
        file_put_contents("$this->dir/files/2019-01/00001/extra.txt", 'x');

        $problems = implode("\n", $this->problems(false));
        $this->assertStringContainsString('Λείπει το αρχείο files/2019-01/00001/1-', $problems);
        $this->assertStringContainsString('extra.txt δεν ανήκει στο πακέτο', $problems);
    }

    public function test_a_missing_required_file_or_page_is_found(): void
    {
        unlink("$this->dir/README.txt");
        unlink("$this->dir/protocols/00002.html");
        YearPackageSample::writeSums($this->dir);

        $problems = implode("\n", $this->problems());
        $this->assertStringContainsString('Λείπει το README.txt', $problems);
        $this->assertStringContainsString('Λείπει η σελίδα του πρωτοκόλλου 2', $problems);
    }

    public function test_counts_numbers_and_dates_must_match_the_database(): void
    {
        $this->manifest(function (&$m) {
            $m['counts']['protocols'] = 4;
            $m['numbers']['missing'] = [];
            $m['dates']['last'] = '2019-12-31';
        });

        $problems = implode("\n", $this->problems());
        $this->assertStringContainsString('protocols 3, το manifest λέει 4', $problems);
        $this->assertStringContainsString('οι αριθμοί', $problems);
        $this->assertStringContainsString('οι ημερομηνίες', $problems);
    }

    public function test_the_manifest_is_checked_against_its_schema(): void
    {
        $this->manifest(function (&$m) {
            unset($m['counts']['history']);
            $m['database']['sha256'] = 'not-a-hash';
            $m['files'][0]['size'] = 'big';
        });

        $problems = implode("\n", $this->problems());
        $this->assertStringContainsString('manifest.counts.history: λείπει', $problems);
        $this->assertStringContainsString('manifest.database.sha256: δεν έχει τη σωστή μορφή', $problems);
        $this->assertStringContainsString('manifest.files[0].size: πρέπει να είναι integer', $problems);
    }

    public function test_an_unknown_format_is_refused_not_guessed(): void
    {
        $this->manifest(fn (&$m) => $m['format'] = 2);

        $this->assertSame(['Άγνωστη μορφή πακέτου (2): χρειάζεται νεότερη έκδοση για να διαβαστεί.'], $this->problems());
    }

    public function test_a_database_left_with_a_journal_is_found(): void
    {
        file_put_contents("$this->dir/year.sqlite-journal", '');
        YearPackageSample::writeSums($this->dir);

        $this->assertStringContainsString('year.sqlite-journal: η βάση δεν έκλεισε σωστά', implode("\n", $this->problems(false)));
    }

    public function test_a_path_leaving_the_package_is_refused(): void
    {
        file_put_contents("$this->dir/SHA256SUMS", str_repeat('a', 64)."  ../../etc/passwd\n", FILE_APPEND);

        $this->assertStringContainsString('δεν διαβάζεται', implode("\n", $this->problems(false)));
        $this->assertFalse(PackageChecker::safe('../x'));
        $this->assertFalse(PackageChecker::safe('/etc/passwd'));
        $this->assertFalse(PackageChecker::safe('files//x'));
        $this->assertTrue(PackageChecker::safe('files/2019-01/00001/1-a.pdf'));
    }

    public function test_the_checker_never_writes_to_the_package(): void
    {
        $before = hash_file('sha256', "$this->dir/SHA256SUMS").filemtime("$this->dir/year.sqlite");
        chmod("$this->dir/year.sqlite", 0444);
        $this->assertSame([], $this->problems());
        $this->assertSame($before, hash_file('sha256', "$this->dir/SHA256SUMS").filemtime("$this->dir/year.sqlite"));
        $this->assertFileDoesNotExist("$this->dir/year.sqlite-journal");
        $this->assertFileDoesNotExist("$this->dir/year.sqlite-wal");
    }

    public function test_search_ignores_case_accents_and_final_sigma(): void
    {
        $db = PackageChecker::open("$this->dir/year.sqlite");
        $find = fn (string $q) => $db->query("SELECT number FROM protocols_fts JOIN protocols ON protocols.number = protocols_fts.rowid
            WHERE protocols_fts MATCH ".$db->quote('"'.PackageFormat::fold($q).'"*').' ORDER BY number')->fetchAll(PDO::FETCH_COLUMN);

        $this->assertSame([1], array_map('intval', $find('ΕΚΠΑΙΔΕΥΤΙΚΟΎ')));
        $this->assertSame([4], array_map('intval', $find('λειτουργιας')));
        $this->assertSame([4], array_map('intval', $find('Λειτουργίας')));
        $this->assertSame([1, 4], array_map('intval', $find('φ.2.1')));
        $this->assertSame([1, 4], array_map('intval', $find('Παπαδοπουλ')));
    }

    public function test_file_names_are_safe_on_windows_and_keep_their_extension(): void
    {
        $this->assertSame('Αίτηση- άδεια-.pdf', PackageFormat::fileName('Αίτηση: άδεια?.pdf'));
        $this->assertSame('_CON.txt', PackageFormat::fileName('CON.txt'));
        $this->assertSame('_nul', PackageFormat::fileName('nul'));
        $long = PackageFormat::fileName(str_repeat('Πολύ μεγάλο όνομα ', 20).'.pdf');
        $this->assertLessThanOrEqual(PackageFormat::NAME_CHARS, mb_strlen($long));
        $this->assertStringEndsWith('.pdf', $long);
        $this->assertSame('files/2019-03/00123/7-a.pdf', PackageFormat::filePath('2019-03-15', 123, 7, 'a.pdf'));
        $this->assertSame('files/deleted/5/1-a.pdf', PackageFormat::filePath(null, null, 1, 'a.pdf', 5));
    }

    public function test_the_checker_and_the_schema_name_the_same_counts(): void
    {
        $schema = PackageFormat::manifestSchema();
        $this->assertSame(PackageFormat::FORMAT, $schema['properties']['format']['const']);
        $this->assertSame(PackageFormat::KIND, $schema['properties']['kind']['const']);
        $db = new PDO('sqlite::memory:');
        $db->exec(PackageFormat::schemaSql());
        $this->assertSame(PackageFormat::FORMAT, (int) $db->query('PRAGMA user_version')->fetchColumn());
        // every table of year.sqlite but the package's own has its count in the manifest
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'protocols_fts%' AND name NOT IN ('package', 'columns')")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertEqualsCanonicalizing($tables, array_values(array_intersect($schema['properties']['counts']['required'], $tables)));
    }
}
