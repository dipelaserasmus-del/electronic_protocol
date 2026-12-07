<?php

namespace Tests\Feature;

use App\Livewire\OldYearsPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\User;
use App\Models\YearPackage;
use App\Services\Archive\PackageChecker;
use App\Services\Archive\PackageFormat;
use App\Services\Archive\YearPackages;
use App\Services\Archive\YearPackageWriter;
use App\Services\Protocols\ProtocolTrash;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PDO;

/**
 * AR01a (owner, 2026-12-07): ΘΗΣΕΑΣ writes a closed year as a year package (docs/ARCHIVE-PACKAGE.md) into the archive
 * folder, from «Παλαιά έτη (ΑΡΙΑΔΝΗ)», by the scheduler; the package is checked where it is before it is put in place,
 * and the application's data is only read.
 */
class YearPackagesTest extends FeatureTestCase
{
    private string $root;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->root = sys_get_temp_dir().'/ar01a-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->root);
        config(['archive.root' => $this->root]);
        Config::setConfigValueOf('yearInUse', 2026);
        Config::setConfigValueOf('ipiresiasName', 'Σχολείο Δοκιμής & Σία');
        $this->admin = $this->admin();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** 2019: protocols 1, 2, 4 (3 deleted), files live, in the trash, of the deleted protocol, and one already lost */
    private function year2019(): array
    {
        $writer = User::factory()->writer()->create(['name' => 'Μαρία Παπαδοπούλου']);
        $other = User::factory()->writer()->create(['name' => 'Νίκος Γεωργίου']);
        $make = fn (int $n, string $date, array $more = []) => Protocol::factory()->create(['etos' => 2019, 'protocolnum' => $n,
            'protocoldate' => $date, 'user_id' => $writer->id] + $more);
        $p1 = $make(1, '2019-01-07', ['thema' => 'Αίτηση άδειας ΕΚΠΑΙΔΕΥΤΙΚΟΎ', 'fakelos' => 'Φ.2.1', 'in_arxi_ekdosis' => 'Δ/νση Π.Ε.']);
        $p2 = $make(2, '2019-01-08', ['thema' => '<script>alert(1)</script> & σύσκεψη', 'out_to' => 'Δήμος Δοκιμής']);
        $p3 = $make(3, '2019-02-01', ['thema' => 'Λάθος καταχώριση']);
        $p4 = $make(4, '2019-03-15', ['thema' => 'Αναστολή λειτουργίας', 'fakelos' => 'Φ.2.1', 'paratiriseis' => '=HYPERLINK("http://x")']);
        ProtocolAssignment::create(['protocol_id' => $p1->id, 'user_id' => $other->id, 'type' => 'd']);
        ProtocolAssignment::create(['protocol_id' => $p1->id, 'user_id' => $writer->id, 'type' => 'e']);

        $file = function (Protocol $p, string $path, string $content, string $name) {
            Storage::put($path, $content);

            return Attachment::create(['protocol_id' => $p->id, 'name' => $name, 'savedPath' => $path, 'mimeType' => 'application/pdf']);
        };
        $file($p1, 'arxeio/Φ.2.1/1-Αίτηση.pdf', 'request', 'Αίτηση: άδεια?.pdf');
        $file($p4, 'arxeio/Φ.2.1/4-Απόφαση.pdf', 'decision', 'Απόφαση.pdf');
        $file($p4, 'arxeio/Φ.2.1/4-old.docx', 'old draft', 'παλιό.docx')->delete();   // in the trash
        $lost = $file($p4, 'arxeio/Φ.2.1/4-lost.pdf', 'gone', 'χαμένο.pdf');
        Storage::delete('arxeio/Φ.2.1/4-lost.pdf');                                    // lost before (D11)
        $file($p3, 'arxeio/Φ.11/3-wrong.pdf', 'wrong', 'λάθος.pdf');
        $file($p3, 'arxeio/Φ.11/3-draft.pdf', 'draft', 'πρόχειρο.pdf')->delete();   // trashed on its own, before its protocol
        $file($p2, 'arxeio/Φ.11/2-report.pdf', 'report', 'report%20final #2.pdf');      // a name that is not a URL
        app(ProtocolTrash::class)->trash($this->admin, $p3);

        Protocol::factory()->create(['etos' => 2020, 'protocolnum' => 1, 'protocoldate' => '2020-01-02']);   // another year

        return [$p1, $p2, $p4, $lost];
    }

    private function written(int $year = 2019): YearPackage
    {
        $this->assertNull(app(YearPackages::class)->request($year, $this->admin->id));
        app(YearPackages::class)->work();

        return YearPackage::where('year', $year)->latest('id')->first();
    }

    private function db(): PDO
    {
        return PackageChecker::open($this->root.'/2019/year.sqlite');
    }

    public function test_a_closed_year_becomes_a_whole_package_and_nothing_in_the_application_changes(): void
    {
        $this->year2019();
        $files = Storage::allFiles();
        $rows = [Protocol::count(), Attachment::withTrashed()->count(), DB::table('trashed_protocols')->count()];

        $p = $this->written();

        $this->assertSame(YearPackage::OK, $p->status, (string) $p->error);
        $this->assertSame([3, 6, 1, YearPackage::OK], [$p->protocols, $p->files, $p->missing_files, $p->check_status]);
        $dir = $this->root.'/2019';
        $this->assertSame($dir, $p->path());
        $this->assertTrue((new PackageChecker)->check($dir)['ok']);
        $this->assertSame([], glob($this->root.'/.[!.]*') ?: [], 'no partial folder left');

        // the register: Greek labels, names written in, numbers, the folded search
        $db = $this->db();
        $this->assertSame('Αρ. πρωτοκόλλου', $db->query("SELECT label FROM columns WHERE name = 'number'")->fetchColumn());
        $one = $db->query('SELECT * FROM protocols WHERE number = 1')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['2019-01-07', 'Φ.2.1', 'Νίκος Γεωργίου', 'Μαρία Παπαδοπούλου', 'Μαρία Παπαδοπούλου', 'protocols/00001.html'],
            [$one['date'], $one['folder'], $one['handlers'], $one['informed'], $one['registered_by'], $one['page']]);
        $this->assertStringContainsString('αιτηση αδειασ εκπαιδευτικου', $one['search']);
        $m = json_decode(file_get_contents("$dir/manifest.json"), true);
        $this->assertSame(['first' => 1, 'last' => 4, 'missing' => [3]], $m['numbers']);
        $this->assertSame('Σχολείο Δοκιμής & Σία', $m['generator']['organization']);

        // every file: live, in the trash, of the deleted protocol; the lost one said, not hidden
        $files2019 = $db->query('SELECT name, path, number, deleted_protocol, deleted_at IS NOT NULL AS trashed FROM attachments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame(['Αίτηση: άδεια?.pdf', 'report%20final #2.pdf', 'Απόφαση.pdf', 'παλιό.docx', 'λάθος.pdf', 'πρόχειρο.pdf'], array_column($files2019, 'name'));
        $this->assertSame('files/2019-01/00001/1-Αίτηση- άδεια-.pdf', $files2019[0]['path']);
        $this->assertSame('request', file_get_contents("$dir/".$files2019[0]['path']));
        $this->assertSame([1, null], [(int) $files2019[3]['trashed'], $files2019[3]['deleted_protocol']]);
        $this->assertSame([null, 1], [$files2019[4]['number'], (int) $files2019[4]['deleted_protocol']]);
        $this->assertSame('wrong', file_get_contents("$dir/".$files2019[4]['path']));
        // review of AR01a: the file trashed on its own before its protocol was deleted is kept too
        $this->assertSame([null, 1, 'draft'], [$files2019[5]['number'], (int) $files2019[5]['deleted_protocol'], file_get_contents("$dir/".$files2019[5]['path'])]);
        $this->assertStringContainsString('πρόχειρο.pdf', file_get_contents("$dir/register/deleted.html"));
        // review of AR01a: a link to a file whose name has «%20» (kept by the safe name; «#» becomes «-») opens that file
        $this->assertStringContainsString('href="../files/2019-01/00002/1-report%2520final%20-2.pdf"', file_get_contents("$dir/protocols/00002.html"));
        $this->assertFileExists("$dir/files/2019-01/00002/1-report%20final -2.pdf");
        $this->assertSame('χαμένο.pdf', $db->query('SELECT name FROM missing_files')->fetchColumn());
        $this->assertSame('Λάθος καταχώριση', $db->query('SELECT subject FROM deleted_protocols WHERE number = 3')->fetchColumn());
        $this->assertSame('Πρωτόκολλο: Δημιουργία', $db->query("SELECT label FROM history WHERE number = 1 AND action = 'protocol.created'")->fetchColumn(), 'its history, in Greek too');
        $page1 = file_get_contents("$dir/protocols/00001.html");
        $this->assertStringContainsString('<td>07/01/2019</td>', $page1, 'dates as people read them');
        $this->assertStringContainsString('Πρωτόκολλο: Δημιουργία', $page1);
        $this->assertStringContainsString('07/12/2026 10:00', $page1);
        $this->assertSame(0, (int) $db->query('SELECT COUNT(*) FROM protocols WHERE number NOT IN (1, 2, 4)')->fetchColumn(), 'only 2019');
        $this->assertSame([], array_diff(['Μαρία Παπαδοπούλου', 'Νίκος Γεωργίου'], $db->query('SELECT name FROM users')->fetchAll(PDO::FETCH_COLUMN)));
        $this->assertSame(['name', 'username'], array_column($db->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), 'name'), 'no e-mails, no passwords');

        // the pages, readable with no application; text escaped
        $page = file_get_contents("$dir/protocols/00002.html");
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; σύσκεψη', $page);
        $this->assertStringNotContainsString('<script>alert(1)', $page);
        $this->assertStringContainsString('href="../files/2019-01/00001/'.rawurlencode('1-Αίτηση- άδεια-.pdf').'"', file_get_contents("$dir/protocols/00001.html"));
        $this->assertStringContainsString('Αρχείο πρωτοκόλλου 2019 — μόνο για ανάγνωση', file_get_contents("$dir/register/2019-03.html"));
        $this->assertStringContainsString('λάθος.pdf', file_get_contents("$dir/register/deleted.html"));
        $this->assertStringContainsString('<script src="assets/register.js"></script>', file_get_contents("$dir/index.html"));
        $this->assertStringStartsWith('window.ARIADNE_REGISTER = {', file_get_contents("$dir/assets/register.js"));
        $csv = file_get_contents("$dir/register.csv");
        $this->assertStringStartsWith("\u{FEFF}\"Αρ. πρωτοκόλλου\";\"Ημ/νία πρωτοκόλλου\";Φάκελος;Θέμα;", $csv);
        $this->assertStringContainsString(";\"'=HYPERLINK(\"\"http://x\"\")\";", $csv, 'a formula stays text in Excel (Z17c)');
        $readme = file_get_contents("$dir/README.txt");
        $this->assertStringContainsString('ΑΡΧΕΙΟ ΠΡΩΤΟΚΟΛΛΟΥ 2019 — Σχολείο Δοκιμής & Σία', $readme, 'plain text, not HTML-escaped');
        $this->assertStringContainsString('sha256sum -c', $readme);
        $this->assertStringContainsString('href="2019/index.html"', file_get_contents($this->root.'/index.html'), 'the archive lists its years');

        $this->assertSame($files, Storage::allFiles(), 'no file of the application changed');
        $this->assertSame($rows, [Protocol::count(), Attachment::withTrashed()->count(), DB::table('trashed_protocols')->count()]);
    }

    public function test_a_deleted_protocol_s_history_stays_its_own_when_its_number_is_given_again(): void
    {
        // review of AR01a: protocol 3 was deleted and its number given to a new protocol
        $this->year2019();
        $new = Protocol::factory()->create(['etos' => 2019, 'protocolnum' => 3, 'protocoldate' => '2019-02-02', 'thema' => 'Νέο με τον ίδιο αριθμό']);

        $this->written();

        $db = $this->db();
        $live = $db->query('SELECT COUNT(*) FROM history WHERE number = 3 AND deleted_protocol IS NULL')->fetchColumn();
        $old = $db->query('SELECT COUNT(*) FROM history WHERE number = 3 AND deleted_protocol = 1')->fetchColumn();
        $this->assertGreaterThan(0, (int) $live);
        $this->assertGreaterThan(0, (int) $old);
        $page = file_get_contents($this->root.'/2019/protocols/00003.html');
        $this->assertStringContainsString('Νέο με τον ίδιο αριθμό', $page);
        $this->assertStringNotContainsString('Στον κάδο', $page, 'the deleted protocol\'s history is not on the new one\'s page');
    }

    public function test_the_room_needed_counts_the_deleted_protocols_files(): void
    {
        $this->year2019();   // «wrong» and «draft» belong to the deleted protocol 3
        $ids = Protocol::where('etos', 2019)->pluck('id')->merge(\App\Models\TrashedProtocol::where('etos', 2019)->pluck('protocol_id'));
        $total = (int) Attachment::withTrashed()->whereIn('protocol_id', $ids)->sum('size');
        $this->assertGreaterThan((int) Attachment::withTrashed()->whereIn('protocol_id', Protocol::where('etos', 2019)->pluck('id'))->sum('size'), $total);
        $this->assertSame((int) ($total * 1.02) + YearPackages::MARGIN, YearPackages::needed(2019));
    }

    public function test_a_cancel_asked_during_the_final_check_is_honoured(): void
    {
        // review of AR01a: the package is not put in place
        $this->year2019();
        $checking = false;
        try {
            (new YearPackageWriter)->write(2019, $this->root,
                function (string $what) use (&$checking) { $checking = str_starts_with($what, 'Έλεγχος'); },
                function () use (&$checking) { if ($checking) { throw new \App\Services\Backups\Cancelled(); } });
            $this->fail('not cancelled');
        } catch (\App\Services\Backups\Cancelled) {
        }
        $this->assertDirectoryDoesNotExist($this->root.'/2019');
    }

    public function test_only_closed_years_with_protocols_and_a_ready_folder_one_at_a_time(): void
    {
        $this->year2019();
        Protocol::factory()->create(['etos' => 2026, 'protocolnum' => 1, 'protocoldate' => '2026-01-02']);
        $packages = app(YearPackages::class);

        $this->assertStringContainsString('δεν έχει κλείσει', $packages->request(2026, null));
        $this->assertStringContainsString('δεν έχει πρωτόκολλα', $packages->request(2015, null));
        $this->assertNull($packages->request(2019, null));
        $this->assertSame('Γράφεται ήδη ένα πακέτο: ένα κάθε φορά.', $packages->request(2020, null));
        config(['archive.root' => $this->root.'/missing']);
        $this->assertStringContainsString('ARCHIVE_DIR', $packages->request(2020, null));
        $this->assertSame(1, YearPackage::count());
    }

    public function test_a_year_changed_while_it_is_written_fails_and_leaves_nothing(): void
    {
        [$p1] = $this->year2019();
        $this->app->instance(YearPackageWriter::class, new class($p1) extends YearPackageWriter
        {
            public function __construct(private Protocol $p) {}

            public function write(int $year, string $root, ?callable $progress = null, ?callable $stopIfCancelled = null): array
            {
                return parent::write($year, $root, function (string $what) use ($progress) {
                    if (str_starts_with($what, 'Οι σελίδες')) {
                        $this->p->update(['thema' => 'Άλλαξε στο μεταξύ']);   // someone edits the year meanwhile
                    }
                    $progress && $progress($what);
                }, $stopIfCancelled);
            }
        });

        $p = $this->written();

        $this->assertSame(YearPackage::FAILED, $p->status);
        $this->assertStringContainsString('άλλαξε όσο γραφόταν', $p->error);
        $this->assertDirectoryDoesNotExist($this->root.'/2019');
        $this->assertSame([], glob($this->root.'/.[!.]*') ?: []);
    }

    public function test_cancelled_waiting_or_while_written(): void
    {
        $this->year2019();
        $packages = app(YearPackages::class);
        $packages->request(2019, null);
        $waiting = YearPackage::sole();
        $packages->cancel($waiting, $this->admin->id);
        $this->assertSame([YearPackage::CANCELLED, $this->admin->id], [$waiting->fresh()->status, $waiting->fresh()->cancelled_by]);

        $packages->request(2019, null);
        $running = YearPackage::latest('id')->first();
        $running->update(['status' => YearPackage::RUNNING, 'cancel_requested_at' => CarbonImmutable::now()]);
        $running->update(['status' => YearPackage::QUEUED]);   // claimed by work() below, the cancel already asked
        $packages->work();

        $this->assertSame(YearPackage::CANCELLED, $running->fresh()->status);
        $this->assertDirectoryDoesNotExist($this->root.'/2019');
        $this->assertSame([], glob($this->root.'/.[!.]*') ?: []);
    }

    public function test_a_new_package_replaces_the_old_one_only_once_it_is_checked(): void
    {
        $this->year2019();
        $first = $this->written();
        file_put_contents($this->root.'/2019/marker-of-the-old-one', 'x');
        $this->travel(1)->minutes();

        $second = $this->written();

        $this->assertSame(YearPackage::OK, $second->status, (string) $second->error);
        $this->assertSame([YearPackage::CANCELLED, 'Αντικαταστάθηκε από νεότερο πακέτο.'], [$first->fresh()->status, $first->fresh()->error]);
        $this->assertFileDoesNotExist($this->root.'/2019/marker-of-the-old-one');
        $this->assertTrue((new PackageChecker)->check($this->root.'/2019')['ok']);
        $this->assertSame([], glob($this->root.'/.[!.]*') ?: [], 'the old one removed after the swap');
    }

    public function test_the_check_reads_the_package_again_and_finds_damage(): void
    {
        $this->year2019();
        $p = $this->written();
        $file = glob($this->root.'/2019/files/2019-03/00004/*Απόφαση.pdf')[0];
        file_put_contents($file, 'tampered');

        $this->assertTrue(app(YearPackages::class)->requestCheck($p));
        app(YearPackages::class)->work();

        $p->refresh();
        $this->assertSame(YearPackage::FAILED, $p->check_status);
        $this->assertStringContainsString('Απόφαση.pdf', $p->check_error);
    }

    public function test_a_package_cut_off_by_a_switched_off_server_is_closed_and_its_partial_folder_removed(): void
    {
        $this->year2019();
        YearPackage::create(['year' => 2019, 'status' => YearPackage::RUNNING, 'requested_at' => CarbonImmutable::now()]);
        File::ensureDirectoryExists($this->root.'/.2019.partial/files');
        YearPackage::create(['year' => 2019, 'status' => YearPackage::QUEUED, 'requested_at' => CarbonImmutable::now()]);

        app(YearPackages::class)->work();

        $this->assertStringContainsString('Διακόπηκε', YearPackage::first()->error);
        $this->assertSame(YearPackage::OK, YearPackage::latest('id')->first()->status);
    }

    public function test_the_page_for_administrators_only(): void
    {
        $this->year2019();
        $this->actingAs($this->writer())->get('/old-years')->assertForbidden();
        $this->actingAs($this->manager())->get('/old-years')->assertForbidden();

        $this->actingAs($this->admin)->get('/old-years')->assertOk()
            ->assertSee('Παλαιά έτη (ΑΡΙΑΔΝΗ)')->assertSee($this->root)->assertSee('Δημιουργία πακέτου');
        Livewire::test(OldYearsPage::class)
            ->call('requestPackage', 2019)
            ->assertSee('Ζητήθηκε το πακέτο του 2019')
            ->assertSee('Σε αναμονή');
        app(YearPackages::class)->work();
        Livewire::test(OldYearsPage::class)->assertSee('Πακέτο ✓')->assertSee('1 αρχεία έλειπαν ήδη από την εφαρμογή')->assertSee('Νέο πακέτο');
        $this->assertStringContainsString('/old-years', json_encode(\App\Support\Navigation::manage($this->admin)));
        $this->assertStringNotContainsString('/old-years', json_encode(\App\Support\Navigation::manage($this->manager())));
    }

    public function test_the_archive_command_and_the_format_s_file_names(): void
    {
        $this->year2019();
        app(YearPackages::class)->request(2019, null);
        $this->artisan('archive:packages')->expectsOutputToContain('2019: ok')->assertSuccessful();
        $this->artisan('archive:check', ['path' => $this->root.'/2019'])->expectsOutputToContain('✓ Έτος 2019: 3 πρωτόκολλα, 6 αρχεία')->assertSuccessful();
        $this->assertSame(PackageFormat::protocolPage(4), $this->db()->query('SELECT page FROM protocols WHERE number = 4')->fetchColumn());
    }
}
