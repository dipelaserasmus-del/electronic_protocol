<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\Protocol;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\DailyBackups;
use App\Services\Protocols\ProtocolTrash;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ZipArchive;

/**
 * R6p (owner, 2026-12-03): the daily backup. A zip a day with the protocols registered, changed or deleted since the
 * previous one (CSV, every field) and their attachments (R6q: no longer the database: the full backup holds it); to the administrator's folder or the
 * app's own; at its time, or as soon as the server is on again; the administrators told by e-mail and, on errors, in the app.
 */
class DailyBackupTest extends FeatureTestCase
{
    private const DAY = '2026-12-03';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 09:00'));
        $this->setting('dailyBackup', '1');
        $this->setting('dailyBackupTime', '20:00');
        $this->setting('dailyBackupSince', self::DAY.' 08:00:00');
    }

    private function backups(): DailyBackups
    {
        return app(DailyBackups::class);
    }

    /** @return list<DailyBackup> */
    private function runAt(string $when): array
    {
        $this->travelTo(CarbonImmutable::parse($when));

        return $this->backups()->runDue(CarbonImmutable::now());
    }

    private function protocol(array $fields = []): Protocol
    {
        return Protocol::factory()->create($fields);
    }

    private function attach(Protocol $p, string $name, string $content): Attachment
    {
        $path = 'arxeio/Φ.1/'.$p->protocolnum.'-'.$name;
        Storage::put($path, $content);

        return Attachment::create(['protocol_id' => $p->id, 'name' => $name, 'savedPath' => $path, 'mimeType' => 'application/pdf']);
    }

    /** @return array{zip: ZipArchive, rows: list<array<string, string>>, names: list<string>} */
    private function open(DailyBackup $run): array
    {
        $this->assertNotNull($run->archivePath(), 'the archive is in its folder');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($run->archivePath(), ZipArchive::CHECKCONS));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $csv = $zip->getFromName('protocols-'.$run->day->format('Y-m-d').'.csv');
        $this->assertNotFalse($csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'UTF-8 with the BOM, for Excel');
        $h = fopen('php://memory', 'r+');
        fwrite($h, substr($csv, 3));
        rewind($h);
        $head = fgetcsv($h, null, ';', '"', '');
        $rows = [];
        while (($r = fgetcsv($h, null, ';', '"', '')) !== false) {
            $rows[] = array_combine($head, $r);
        }

        return ['zip' => $zip, 'rows' => $rows, 'names' => $names];
    }

    public function test_off_by_default_nothing_runs(): void
    {
        Config::where('key', 'dailyBackup')->delete();
        $this->assertSame([], $this->runAt(self::DAY.' 21:00'));
        $this->assertSame(0, DailyBackup::count());
        $this->assertNull(DailyBackups::alert());
    }

    public function test_the_first_is_the_first_time_after_it_was_turned_on(): void
    {
        $this->setting('dailyBackupSince', self::DAY.' 21:00:00');
        $this->assertSame([], $this->runAt(self::DAY.' 21:05'), 'not today\'s 20:00, already past when turned on');
        $this->assertCount(1, $this->runAt('2026-12-04 20:00'));
    }

    /** review of R6p: the server off from the first evening on: the missed first days are made, nothing left out */
    public function test_days_missed_before_the_first_good_backup_are_made_too(): void
    {
        $this->protocol(['protocolnum' => 1]);   // 09:00 of the day it was turned on (08:00)
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->protocol(['protocolnum' => 2]);

        $runs = $this->runAt('2026-12-05 08:00');

        $this->assertSame(['2026-12-03', '2026-12-04'], array_map(fn ($r) => $r->day->format('Y-m-d'), $runs));
        $this->assertSame(['1'], array_column($this->open($runs[0])['rows'], 'Αρ. πρωτοκόλλου'));
        $this->assertSame(['2'], array_column($this->open($runs[1])['rows'], 'Αρ. πρωτοκόλλου'));
    }

    /** review of R6p: files missing from the disk make the backup incomplete: e-mail (also «only errors») and banner */
    public function test_missing_files_are_told(): void
    {
        $this->admin();
        $this->setting('dailyBackupNotify', 'errors');
        $p = $this->protocol(['protocolnum' => 1]);
        Attachment::create(['protocol_id' => $p->id, 'name' => 'χαμένο.pdf', 'savedPath' => 'arxeio/Φ.1/χαμένο.pdf']);

        [$run] = $this->runAt(self::DAY.' 20:00');

        $this->assertSame([DailyBackup::OK, 1], [$run->status, $run->missing_files]);
        $this->assertStringContainsString('ΣΦΑΛΜΑ', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $alert = DailyBackups::alert();
        $this->assertSame(['warning', $run->id], [$alert['type'], $alert['id']]);
        $this->assertStringContainsString('λείπουν 1 συνημμένα', $alert['message']);
    }

    /** review of R6p: a deleted protocol's number given again the same day, files of the same name: both kept */
    public function test_two_files_of_the_same_name_and_number_are_both_kept(): void
    {
        $admin = $this->admin();
        $first = $this->protocol(['protocolnum' => 9, 'etos' => 2026]);
        $this->attach($first, 'ίδιο.pdf', 'ΠΡΩΤΟ');
        app(ProtocolTrash::class)->trash($admin, $first);
        $second = $this->protocol(['protocolnum' => 9, 'etos' => 2026]);
        Storage::put('arxeio/Φ.2/9-ίδιο.pdf', 'ΔΕΥΤΕΡΟ');
        Attachment::create(['protocol_id' => $second->id, 'name' => 'ίδιο.pdf', 'savedPath' => 'arxeio/Φ.2/9-ίδιο.pdf']);

        [$run] = $this->runAt(self::DAY.' 20:00');

        $this->assertSame([DailyBackup::OK, 2], [$run->status, $run->attachments]);
        $zip = $this->open($run)['zip'];
        $this->assertSame(['ΔΕΥΤΕΡΟ', 'ΠΡΩΤΟ'], [$zip->getFromName('attachments/2026/9/9-ίδιο.pdf'), $zip->getFromName('attachments/2026/9/9-ίδιο (2).pdf')]);
    }

    /**
     * Z41: two files of one protocol whose names differ only in capitals or in their Unicode form (a Mac's NFD) are one
     * name on Windows, where the archive is opened: the second is «(2)» (it was only for the same capitals and form).
     */
    public function test_names_one_on_windows_are_kept_apart_in_the_archive(): void
    {
        $this->admin();
        $p = $this->protocol(['protocolnum' => 11, 'etos' => 2026]);
        $this->attach($p, 'Αίτηση.pdf', 'ΠΡΩΤΟ');
        $nfd = \Normalizer::normalize('ΑΊΤΗΣΗ.pdf', \Normalizer::FORM_D);
        Storage::put('arxeio/Φ.2/11-'.$nfd, 'ΔΕΥΤΕΡΟ');
        Attachment::create(['protocol_id' => $p->id, 'name' => $nfd, 'savedPath' => 'arxeio/Φ.2/11-'.$nfd, 'mimeType' => 'application/pdf']);

        [$run] = $this->runAt(self::DAY.' 20:00');

        $names = array_values(array_filter($this->open($run)['names'], fn ($n) => str_starts_with($n, 'attachments/2026/11/')));
        $this->assertCount(2, $names);
        $this->assertCount(2, array_unique(array_map(\App\Support\FileNames::windowsKey(...), $names)), implode(' | ', $names));
    }

    /** review of R6p: a file uploaded and removed on its own between two backups is in the archive (from the trash) */
    public function test_a_file_removed_on_its_own_before_the_backup_is_kept(): void
    {
        $writer = $this->writer();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00'));
        $p = $this->protocol(['protocolnum' => 3, 'etos' => 2026]);
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 10:00'));
        $a = $this->attach($p, 'λάθος.pdf', 'ΑΦΑΙΡΕΘΗΚΕ');
        $this->actingAs($writer);
        app(\App\Services\Attachments\Trash::class)->trash($a, $writer);

        // review of R6p: also when the protocol is deleted afterwards, before the backup
        $other = $this->protocol(['protocolnum' => 4, 'etos' => 2026]);
        $b = $this->attach($other, 'πρώτα.pdf', 'ΠΡΩΤΑ ΑΦΑΙΡΕΘΗΚΕ');
        app(\App\Services\Attachments\Trash::class)->trash($b, $writer);
        app(ProtocolTrash::class)->trash($writer, $other);

        // review of R6p: an ΑΔΑ-only row (no file) removed on its own keeps its ΑΔΑ in the CSV
        $adaOnly = Attachment::create(['protocol_id' => $p->id, 'ada' => 'ΑΔΑ-ΜΟΝΟ-3']);
        $this->actingAs($writer);
        app(\App\Services\Attachments\Trash::class)->trash($adaOnly, $writer);

        [$run] = $this->runAt(self::DAY.' 20:00');

        ['zip' => $zip, 'rows' => $rows] = $this->open($run);
        $this->assertSame('ΑΔΑ-ΜΟΝΟ-3 (αφαιρέθηκε)', $rows[0]['ΑΔΑ']);
        $this->assertSame('ΠΡΩΤΑ ΑΦΑΙΡΕΘΗΚΕ', $zip->getFromName('attachments/2026/4/4-πρώτα.pdf'));
        $this->assertSame([2, 0], [$run->attachments, $run->missing_files]);
        $this->assertSame('ΑΦΑΙΡΕΘΗΚΕ', $zip->getFromName('attachments/2026/3/3-λάθος.pdf'));
        $this->assertStringContainsString('3-λάθος.pdf (αφαιρέθηκε, στον κάδο)', $rows[0]['Συνημμένα (στο αρχείο zip)']);
    }

    /** review of R6p: a file removed on day 1, its protocol deleted on day 2, both days caught up later: in day 1's */
    public function test_a_removed_file_is_kept_when_its_protocol_goes_on_a_later_missed_day(): void
    {
        $writer = $this->writer();
        $this->setting('dailyBackupSince', '2026-12-01 08:00:00');
        $this->assertCount(2, $this->runAt('2026-12-02 20:00'), 'good ones up to the evening before (1st and 2nd)');
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 10:00'));
        $p = $this->protocol(['protocolnum' => 5, 'etos' => 2026, 'thema' => 'Θα φύγει αύριο']);
        $a = $this->attach($p, 'πρώτη μέρα.pdf', 'ΤΗΣ ΠΡΩΤΗΣ ΜΕΡΑΣ');
        app(\App\Services\Attachments\Trash::class)->trash($a, $writer);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        app(ProtocolTrash::class)->trash($writer, $p);

        $runs = $this->runAt('2026-12-05 08:00');   // the server was off on both evenings

        $this->assertSame(['2026-12-03', '2026-12-04'], array_map(fn ($r) => $r->day->format('Y-m-d'), $runs));
        ['zip' => $zip, 'rows' => $rows] = $this->open($runs[0]);
        $this->assertSame('ΤΗΣ ΠΡΩΤΗΣ ΜΕΡΑΣ', $zip->getFromName('attachments/2026/5/5-πρώτη μέρα.pdf'));
        $this->assertSame([['Αφαιρέθηκαν συνημμένα (στον κάδο)', '5', 'Θα φύγει αύριο']],
            array_map(fn ($r) => [$r['Κατάσταση'], $r['Αρ. πρωτοκόλλου'], $r['Θέμα']], $rows));
        $this->assertSame(1, $runs[0]->attachments);
    }

    public function test_nothing_before_the_time(): void
    {
        DailyBackup::create(['day' => '2026-12-02', 'kind' => 'scheduled', 'status' => 'ok', 'window_to' => '2026-12-02 20:00:00', 'started_at' => '2026-12-02 20:00:00']);
        $this->assertSame([], $this->runAt(self::DAY.' 19:59'));
    }

    public function test_the_archive_holds_the_days_protocols_with_every_field_and_their_files(): void
    {
        $admin = $this->admin();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00'));
        $untouched = $this->protocol(['protocolnum' => 5, 'etos' => 2026, 'thema' => 'Παλιό, χωρίς αλλαγή']);
        $changed = $this->protocol(['protocolnum' => 6, 'etos' => 2026, 'thema' => 'Παλιό']);
        $deleted = $this->protocol(['protocolnum' => 7, 'etos' => 2026, 'thema' => 'Θα διαγραφεί']);
        $this->attach($untouched, 'παλιό.pdf', 'ΠΑΛΙΟ');
        $this->attach($deleted, 'διαγραμμένο.pdf', 'ΣΤΟΝ ΚΑΔΟ')->update(['ada' => 'ΑΔΑ-ΔΟΚΙΜΗ-7']);
        \App\Models\ProtocolAssignment::create(['protocol_id' => $deleted->id, 'user_id' => $admin->id, 'type' => 'd']);

        $this->travelTo(CarbonImmutable::parse(self::DAY.' 11:00'));
        $new = $this->protocol(['protocolnum' => 41, 'etos' => 2026, 'thema' => '=HYPERLINK("x")', 'in_num' => 'Φ.12/3', 'in_date' => '2026-12-01',
            'in_arxi_ekdosis' => 'Δήμος Δοκιμής', 'keywords' => 'δοκιμή', 'paratiriseis' => "δύο\nγραμμές", 'user_id' => $admin->id]);
        $this->attach($new, 'έγγραφο.pdf', '%PDF ΝΕΟ');
        $this->attach($new, 'πίνακας.xlsx', 'XLSX');
        $changed->update(['paratiriseis' => 'άλλαξε σήμερα']);
        app(ProtocolTrash::class)->trash($admin, $deleted);

        [$run] = $this->runAt(self::DAY.' 20:00');

        $this->assertSame([DailyBackup::OK, 'scheduled', 1, 1, 1, 3, 0], [$run->status, $run->kind, $run->protocols_new,
            $run->protocols_changed, $run->protocols_deleted, $run->attachments, $run->missing_files]);
        $this->assertSame('daily-2026-12-03_2000.zip', $run->archive);
        $this->assertSame(BackupDestination::defaultPath(), $run->directory, 'no folder chosen: the app\'s own');
        $this->assertFileExists($run->directory.'/'.\App\Services\Backups\BackupPresence::MARKER, 'Z57: the folder is marked as a folder of backups');
        ['zip' => $zip, 'rows' => $rows, 'names' => $names] = $this->open($run);
        $this->assertSame(['6', '41', '7'], array_column($rows, 'Αρ. πρωτοκόλλου'), 'by number, the deleted last; not the untouched');
        [$rows[0], $rows[1]] = [$rows[1], $rows[0]];   // the new one first below
        $this->assertSame(['Νέο', 'Αλλαγή'], [$rows[0]['Κατάσταση'], $rows[1]['Κατάσταση']]);
        $this->assertStringStartsWith('Διαγράφηκε 03/12/2026 11:00', $rows[2]['Κατάσταση']);
        $this->assertSame('Θα διαγραφεί', $rows[2]['Θέμα']);
        // review of R6p: a deleted protocol's files come along, from the trash
        $this->assertSame('ΣΤΟΝ ΚΑΔΟ', $zip->getFromName('attachments/2026/7/7-διαγραμμένο.pdf'));
        $this->assertSame('attachments/2026/7/7-διαγραμμένο.pdf', $rows[2]['Συνημμένα (στο αρχείο zip)']);
        // review of R6p: its assignments and ΑΔΑ from the trash's snapshot, not blanks
        $this->assertSame([$admin->name, 'ΑΔΑ-ΔΟΚΙΜΗ-7'], [$rows[2]['Διεκπεραίωση (χρήστες)'], $rows[2]['ΑΔΑ']]);
        $this->assertSame("'=HYPERLINK(\"x\")", $rows[0]['Θέμα'], 'Z17c: a formula stays text in Excel');
        $this->assertSame(['Φ.12/3', '01/12/2026', 'Δήμος Δοκιμής', 'δοκιμή', "δύο\nγραμμές", $admin->name],
            [$rows[0]['Αρ. εισερχομένου'], $rows[0]['Ημ/νία εισερχομένου'], $rows[0]['Αρχή έκδοσης'], $rows[0]['Λέξεις κλειδιά'],
                $rows[0]['Παρατηρήσεις'], $rows[0]['Καταχωρίστηκε από']]);
        $this->assertSame('άλλαξε σήμερα', $rows[1]['Παρατηρήσεις']);
        $file = 'attachments/'.$new->etos.'/41/41-έγγραφο.pdf';
        $this->assertContains($file, $names);
        $this->assertSame('%PDF ΝΕΟ', $zip->getFromName($file));
        $this->assertStringContainsString($file, $rows[0]['Συνημμένα (στο αρχείο zip)']);
        $this->assertEmpty(preg_grep('/παλιό\.pdf$/', $names), 'files of protocols that did not change are not copied again');
        $this->assertEmpty(preg_grep('/^vasi-dedomenon\//', $names), 'no database: the full backup holds it (R6q)');
    }

    public function test_the_administrators_get_an_e_mail_for_each_backup(): void
    {
        $admin = $this->admin();
        $this->admin()->update(['active' => null]);   // inactive: not told
        $this->writer();
        $this->protocol();
        $this->runAt(self::DAY.' 20:00');

        $mails = $this->sentMails('intra-mail');
        $this->assertCount(1, $mails);
        $to = array_map(fn ($a) => $a->getAddress(), $mails[0]->getOriginalMessage()->getTo());
        $this->assertSame([$admin->email], $to);
        $this->assertStringStartsWith('Αντίγραφο ασφαλείας 03/12/2026: ολοκληρώθηκε', $mails[0]->getOriginalMessage()->getSubject());

        $this->setting('dailyBackupNotify', 'errors');
        $this->protocol();
        $this->runAt('2026-12-04 20:00');
        $this->assertCount(1, $this->sentMails('intra-mail'), '«Μόνο για σφάλματα»: no e-mail for a good one');
    }

    /** owner, 2026-12-03: each administrator turns the e-mails off for themselves (on by default); the system operator by .env */
    public function test_each_administrator_chooses_and_the_system_operator_is_added_by_env(): void
    {
        $wants = $this->admin();
        $notMe = $this->admin();
        $this->assertSame('on', \App\Support\UserPreferences::get($notMe, 'backupMail'), 'on unless they turn it off');
        $this->actingAs($notMe)->postJson('/preferences', ['key' => 'backupMail', 'value' => 'off'])->assertOk();
        config(['backups.notify_emails' => 'sysops@example.test, not-an-address; '.strtoupper($wants->email)]);

        $this->protocol();
        $this->runAt(self::DAY.' 20:00');

        $to = array_map(fn ($a) => $a->getAddress(), $this->sentMails('intra-mail')->map(fn ($m) => $m->getOriginalMessage()->getTo()[0])->all());
        sort($to);
        $expected = [$wants->email, 'sysops@example.test'];
        sort($expected);
        $this->assertSame($expected, $to, 'not the one who turned it off; the address once; a wrong address left out');

        Livewire::actingAs($notMe)->test(BackupPage::class)->assertSeeHtml('data-preference="backupMail"');
        $this->actingAs($this->writer())->get('/home/list')->assertDontSee('data-preference="backupMail"', false);
    }

    public function test_what_comes_after_the_time_goes_into_the_next_days_backup(): void
    {
        $this->protocol(['protocolnum' => 1]);
        $this->assertCount(1, $this->runAt(self::DAY.' 20:00'));
        $this->assertSame([], $this->runAt(self::DAY.' 20:01'), 'once a day');

        $this->travelTo(CarbonImmutable::parse(self::DAY.' 21:30'));
        $this->protocol(['protocolnum' => 2]);
        $this->assertSame([], $this->runAt('2026-12-04 19:00'));
        [$next] = $this->runAt('2026-12-04 20:00');

        $this->assertSame(self::DAY.' 20:00', $next->window_from->format('Y-m-d H:i'));
        $this->assertSame(['2'], array_column($this->open($next)['rows'], 'Αρ. πρωτοκόλλου'));
    }

    public function test_days_missed_while_the_server_was_off_are_made_when_it_is_on_again(): void
    {
        $this->admin();
        $this->protocol(['protocolnum' => 1]);
        $this->runAt(self::DAY.' 20:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00'));
        $this->protocol(['protocolnum' => 2]);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00'));
        $this->protocol(['protocolnum' => 3]);

        // switched off on the 4th at 14:00, on again on the 6th at 08:00
        $runs = $this->runAt('2026-12-06 08:00');

        $this->assertSame(['2026-12-04', '2026-12-05'], array_map(fn ($r) => $r->day->format('Y-m-d'), $runs));
        $this->assertSame(['catch-up', 'catch-up'], array_column(array_map(fn ($r) => $r->toArray(), $runs), 'kind'));
        $this->assertSame(['2'], array_column($this->open($runs[0])['rows'], 'Αρ. πρωτοκόλλου'));
        $this->assertSame(['3'], array_column($this->open($runs[1])['rows'], 'Αρ. πρωτοκόλλου'));
        $this->assertCount(2, $this->sentMails('intra-mail'), 'one e-mail for the 3rd, one for both missed days');
        $this->assertStringContainsString('04/12/2026 – 05/12/2026', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $this->assertSame([], $this->runAt('2026-12-06 08:01'));
    }

    public function test_a_failure_is_told_retried_and_its_changes_go_into_the_next_good_one(): void
    {
        $this->admin();
        $this->protocol(['protocolnum' => 1]);
        Storage::put(BackupDestination::DEFAULT_DIR, 'a file where the folder should be');

        [$failed] = $this->runAt(self::DAY.' 20:00');
        $this->assertSame(DailyBackup::FAILED, $failed->status);
        $this->assertStringContainsString('ΣΦΑΛΜΑ', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $alert = DailyBackups::alert();
        $this->assertSame(['danger', $failed->id], [$alert['type'], $alert['id']]);

        $this->assertSame([], $this->runAt(self::DAY.' 20:10'), 'tried again only after '.DailyBackups::RETRY_MINUTES.' minutes');
        $this->assertCount(1, $this->runAt(self::DAY.' 20:31'));
        $this->assertCount(1, $this->runAt(self::DAY.' 21:02'));
        $this->assertSame([], $this->runAt(self::DAY.' 21:40'), 'at most '.DailyBackups::MAX_TRIES.' tries');

        Storage::delete(BackupDestination::DEFAULT_DIR);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->protocol(['protocolnum' => 2]);
        [$good] = $this->runAt('2026-12-04 20:00');
        $this->assertSame(DailyBackup::OK, $good->status);
        // review of R6p: no good run before: from the start of the day it was turned on, so the failed first day is in it
        $this->assertSame(self::DAY.' 00:00', $good->window_from->format('Y-m-d H:i'));
        $this->assertSame(['1', '2'], array_column($this->open($good)['rows'], 'Αρ. πρωτοκόλλου'));
        $this->assertNull(DailyBackups::alert(), 'a later good backup clears the banner');
    }

    /** Z52 (Codex review R06): the first window starts at midnight of the day they were turned on, that moment included */
    public function test_the_first_backup_has_a_change_made_at_midnight_exactly_and_each_change_is_in_one_backup(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 00:00:00'));
        $this->protocol(['protocolnum' => 1]);
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 00:00:01'));
        $this->protocol(['protocolnum' => 2]);
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 20:00:00'));
        $this->protocol(['protocolnum' => 3]);   // at the cutoff: in this one
        [$first] = $this->runAt(self::DAY.' 20:00');
        $this->assertSame(self::DAY.' 00:00', $first->window_from->format('Y-m-d H:i'), 'the stored window still says midnight');
        $this->assertSame(['1', '2', '3'], array_column($this->open($first)['rows'], 'Αρ. πρωτοκόλλου'));

        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->protocol(['protocolnum' => 4]);
        [$next] = $this->runAt('2026-12-04 20:00');
        $this->assertSame(['4'], array_column($this->open($next)['rows'], 'Αρ. πρωτοκόλλου'), 'later windows start after the cutoff: none twice');
    }

    public function test_the_failed_days_changes_are_not_lost(): void
    {
        $this->setting('dailyBackupSince', '2026-12-01 08:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00'));
        $this->protocol(['protocolnum' => 1]);
        $this->runAt('2026-12-02 20:00');   // a good one the day before
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 10:00'));
        $this->protocol(['protocolnum' => 2]);
        Storage::deleteDirectory(BackupDestination::DEFAULT_DIR);
        Storage::put(BackupDestination::DEFAULT_DIR, 'x');
        $this->assertSame(DailyBackup::FAILED, $this->runAt(self::DAY.' 20:00')[0]->status);
        Storage::delete(BackupDestination::DEFAULT_DIR);

        [$retry] = $this->runAt(self::DAY.' 20:31');
        $this->assertSame(DailyBackup::OK, $retry->status);
        $this->assertSame('2026-12-02 20:00', $retry->window_from->format('Y-m-d H:i'));
        $this->assertSame(['2'], array_column($this->open($retry)['rows'], 'Αρ. πρωτοκόλλου'));
    }

    public function test_the_chosen_folder_is_used_and_a_missing_one_falls_back_to_the_apps(): void
    {
        $this->admin();
        $dir = sys_get_temp_dir().'/r6p-'.bin2hex(random_bytes(3));
        $this->setting('dailyBackupDir', $dir);
        $this->protocol();
        [$run] = $this->runAt(self::DAY.' 20:00');
        $this->assertSame([DailyBackup::OK, $dir, false], [$run->status, $run->directory, $run->fell_back]);
        $this->assertFileExists($dir.'/'.$run->archive);
        $this->assertSame([], glob($dir.'/.*.partial'), 'no half-written file left');

        // the share is not mounted any more: the backup is still made, in the app's folder, and the administrators are told
        $this->setting('dailyBackupDir', '/proc/not-a-share');
        $this->protocol();
        [$fallback] = $this->runAt('2026-12-04 20:00');
        $this->assertSame([DailyBackup::OK, BackupDestination::defaultPath(), true], [$fallback->status, $fallback->directory, $fallback->fell_back]);
        $this->assertStringContainsString('/proc/not-a-share', $fallback->error);
        $this->assertStringContainsString('ΣΦΑΛΜΑ', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $this->assertSame('warning', DailyBackups::alert()['type']);
        @unlink($dir.'/'.$run->archive);
        @rmdir($dir);
    }

    public function test_old_archives_are_removed_after_the_keeping_days(): void
    {
        $this->setting('dailyBackupKeepDays', '2');
        [$first] = $this->runAt(self::DAY.' 20:00');
        $this->runAt('2026-12-04 20:00');
        $this->runAt('2026-12-05 20:00');
        $this->assertNotNull($first->fresh()->archivePath());
        $this->runAt('2026-12-06 20:00');

        $this->assertNull($first->fresh()->archive, 'older than 2 days');
        $this->assertFileDoesNotExist($first->directory.'/'.$first->archive);
        $this->assertSame(4, DailyBackup::count(), 'the rows stay, as the days\' record');
    }

    /** review of R6p: a folder that is not there when old archives are removed keeps them listed, for later */
    public function test_old_archives_on_an_unplugged_disk_stay_listed(): void
    {
        $this->setting('dailyBackupKeepDays', '1');
        $dir = sys_get_temp_dir().'/r6p-usb-'.bin2hex(random_bytes(3));
        $this->setting('dailyBackupDir', $dir);
        [$first] = $this->runAt(self::DAY.' 20:00');
        rename($dir, $dir.'-away');   // unplugged
        $this->setting('dailyBackupDir', '');
        $this->runAt('2026-12-04 20:00');
        $this->runAt('2026-12-05 20:00');
        $this->assertSame('daily-2026-12-03_2000.zip', $first->fresh()->archive, 'kept while the disk is away');

        rename($dir.'-away', $dir);   // back
        $this->runAt('2026-12-06 20:00');
        $this->assertNull($first->fresh()->archive);
        $this->assertFileDoesNotExist($dir.'/daily-2026-12-03_2000.zip');
        @rmdir($dir);
    }

    /** review of R6p: «Διαγραφή» that cannot delete the file keeps it listed and says so */
    public function test_a_file_that_cannot_be_deleted_stays_listed(): void
    {
        $admin = $this->admin();
        [$run] = $this->runAt(self::DAY.' 20:00');
        $path = $run->archivePath();
        rename($path, $path.'.tmp');
        mkdir($path);   // a folder in the file's place: unlink() fails, as on a read-only disk
        try {
            Livewire::actingAs($admin)->test(BackupPage::class)->call('deleteDaily', $run->id)->assertDispatched('toast', type: 'error');
            $this->assertSame($run->archive, $run->fresh()->archive);
        } finally {
            rmdir($path);
            rename($path.'.tmp', $path);
        }
    }

    public function test_a_backup_not_made_shows_a_warning(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 21:00'));
        $this->assertNull(DailyBackups::alert(), 'not before '.DailyBackups::OVERDUE_MINUTES.' minutes');
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 22:30'));
        $alert = DailyBackups::alert();
        $this->assertSame('warning', $alert['type']);
        $this->assertStringContainsString('scheduler', $alert['message']);

        $this->setting('dailyBackupSince', self::DAY.' 21:00:00');
        $this->assertNull(DailyBackups::alert(), 'not for a time before it was turned on');
    }

    public function test_the_banner_shows_to_administrators_until_seen(): void
    {
        $admin = $this->admin();
        Storage::put(BackupDestination::DEFAULT_DIR, 'x');
        [$failed] = $this->runAt(self::DAY.' 20:00');

        $this->actingAs($this->writer())->get('/home')->assertDontSee('daily-backup-alert', false);
        $this->actingAs($admin)->get('/home')->assertSee('daily-backup-alert', false)->assertSee('απέτυχε');
        $this->actingAs($this->writer())->post('/dailyBackupSeen/'.$failed->id);
        $this->assertNull($failed->fresh()->alert_seen_at, 'only administrators');
        $this->actingAs($admin)->post('/dailyBackupSeen/'.$failed->id)->assertRedirect();
        $this->actingAs($admin)->get('/home')->assertDontSee('daily-backup-alert', false);
    }

    /**
     * Z33 (C29): the CSV of the day's protocols (every field) is written to a temporary file while the zip is made. A run
     * cut off (a «Αντίγραφο τώρα» whose request PHP-FPM killed) leaves it behind: in storage/app it was a file of
     * protocol data that every later full backup copied and every restore brought back. It is made in storage/framework.
     */
    public function test_the_days_csv_is_made_outside_the_files_a_full_backup_holds(): void
    {
        $dir = \App\Services\Backups\DailyArchive::tempDir();
        foreach ([storage_path('app'), \App\Services\Backups\FullBackups::storageRoot()] as $files) {
            $this->assertFalse(str_starts_with(rtrim($dir, '/').'/', rtrim($files, '/').'/'), "$dir is inside $files");
        }
        $this->protocol(['protocolnum' => 1]);
        [$run] = $this->runAt(self::DAY.' 20:00');
        $this->assertSame(DailyBackup::OK, $run->status, (string) $run->error);
        $this->assertSame([], array_merge(glob($dir.'/dailycsv*') ?: [], glob(storage_path('app').'/dailycsv*') ?: []), 'removed after the run');
    }

    public function test_the_page_lists_the_runs_and_makes_one_now(): void
    {
        $admin = $this->admin();
        $this->protocol(['protocolnum' => 1]);
        Livewire::actingAs($admin)->test(BackupPage::class)
            ->call('runDaily')->assertDispatched('toast', type: 'success')
            ->assertSee('daily-2026-12-03_0900.zip')->assertSee('χειροκίνητο')
            ->assertSee('1 νέα, 0 με αλλαγές, 0 διαγραμμένα')   // owner, 2026-12-04: the «1 / 0 / 0» explained
            ->assertSee('νέα / με αλλαγές / διαγραμμένα, από το προηγούμενο αντίγραφο');
        $run = DailyBackup::sole();
        $this->assertSame(['manual', $admin->id], [$run->kind, $run->user_id]);

        $this->actingAs($admin)->get('/downloadDailyBackup/'.$run->id)->assertOk()->assertDownload('daily-2026-12-03_0900.zip');
        $this->actingAs($this->writer())->get('/downloadDailyBackup/'.$run->id)->assertRedirect();
        Livewire::actingAs($this->writer())->test(BackupPage::class)->assertForbidden();

        // the day's scheduled one follows, for what changed since
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 12:00'));
        $this->protocol(['protocolnum' => 2]);
        [$evening] = $this->runAt(self::DAY.' 20:00');
        $this->assertSame(['2'], array_column($this->open($evening)['rows'], 'Αρ. πρωτοκόλλου'));

        Livewire::actingAs($admin)->test(BackupPage::class)->call('deleteDaily', $run->id);
        $this->assertNull($run->fresh()->archive);
        $this->assertFileDoesNotExist($run->directory.'/daily-2026-12-03_0900.zip');
        $this->actingAs($admin)->get('/downloadDailyBackup/'.$run->id)->assertNotFound();
    }

    public function test_the_settings_check_the_folder_and_remember_when_it_was_turned_on(): void
    {
        $admin = $this->admin();
        Config::where('key', 'dailyBackup')->update(['value' => '0']);
        Config::where('key', 'dailyBackupSince')->delete();
        $page = Livewire::actingAs($admin)->test(SettingsPage::class, ['section' => 'backups']);
        // review of R6p: a doubled «/» or a link into public/ is still public/
        @symlink(public_path(), $link = sys_get_temp_dir().'/r6p-public-link-'.bin2hex(random_bytes(3)));
        foreach (['C:\\Backups' => 'όχι των Windows', 'backups' => 'πλήρη διαδρομή', '/srv/../etc' => '«..»',
            public_path('x') => 'public', str_replace('/public', '//public', public_path('x')) => 'public', $link.'/x' => 'public',
            storage_path('app/public/backups') => 'public',   // review: served through public/storage
            '/proc/no-such' => 'δεν μπορεί'] as $dir => $why) {
            $page->set('values.dailyBackupDir', $dir)->call('save')->assertHasErrors('values.dailyBackupDir');
            $this->assertStringContainsString($why, $page->errors()->first('values.dailyBackupDir'), $dir);
        }
        $dir = sys_get_temp_dir().'/r6p-settings-'.bin2hex(random_bytes(3));
        $page->set('values.dailyBackupDir', $dir)->set('values.dailyBackup', '1')->set('values.dailyBackupTime', '18:30')
            ->call('save')->assertHasNoErrors();
        $this->assertDirectoryExists($dir, 'made when saved');
        $this->assertSame(['1', '18:30', $dir], [Config::getConfigValueOf('dailyBackup'), DailyBackups::time(), BackupDestination::chosen()]);
        $this->assertSame(self::DAY.' 09:00:00', Config::getConfigValueOf('dailyBackupSince'));
        $page->set('values.dailyBackupTime', '03:00')->call('save')->assertHasErrors('values.dailyBackupTime');
        @rmdir($dir);
        @unlink($link);
    }

    public function test_the_scheduler_checks_every_minute_but_not_during_maintenance(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'backups:daily'));
        $this->assertNotNull($event, 'routes/console.php');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertFalse($event->evenInMaintenanceMode, 'ops.sh restore / export-old put the app down: no backup in the middle');
    }

    /**
     * R6x (owner, 2026-12-04: a full backup on the demo did not start): a job killed by a restart of the scheduler
     * container left its «without overlapping» lock, and the scheduler skipped the job silently for up to 12 hours. The
     * container now releases those locks when it starts, before it schedules anything.
     */
    public function test_the_scheduler_container_releases_the_locks_of_jobs_killed_by_a_restart(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));
        $this->assertSame(1, preg_match('/\n  scheduler:\n(.*?)(?=\n  \S|\n\S|\z)/s', $compose, $service), 'the scheduler service');
        // P15: the start is a script (it first waits for the libraries; tests/shell/scheduler-start.test.sh runs it)
        $this->assertMatchesRegularExpression('/^    command: \["sh", "docker\/app\/scheduler-start\.sh"\]$/m', $service[1], 'the start script');
        $start = (string) file_get_contents(base_path('docker/app/scheduler-start.sh'));
        $this->assertMatchesRegularExpression('/^php artisan schedule:clear-cache [^\n]*\nexec php artisan schedule:work\n\z/m',
            $start, 'released before anything is scheduled');

        // what it does: the lock of a backups:full that never finished is gone, so the job runs again
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'backups:full'));
        $this->assertTrue($event->mutex->create($event), 'a run takes the lock');
        $this->assertTrue($event->mutex->exists($event));
        $this->artisan('schedule:clear-cache')->assertSuccessful();
        $this->assertFalse($event->mutex->exists($event), 'released at the start');
    }

    public function test_the_menu_says_antigrafa_asfaleias(): void
    {
        $this->actingAs($this->admin())->get('/backups')->assertOk()
            ->assertSee('Αντίγραφα ασφαλείας')->assertSee('Έντυπα ημερήσια αντίγραφα')->assertDontSee('>Backup<', false);
    }

    /** R6w (owner, 2026-12-04): the daily backups are for reading and printing; the page says they restore nothing */
    public function test_the_page_says_the_daily_backups_are_for_reference_only(): void
    {
        $this->actingAs($this->admin())->get('/backups')->assertOk()
            ->assertSeeInOrder(['Έντυπα ημερήσια αντίγραφα', 'id="daily-reference-only"',
                'Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος.'], false)
            // the three notes of the full backups side by side
            ->assertSeeInOrder(['id="full-notes"', 'id="full-about"', 'id="full-working-hours"', 'id="full-env"'], false);
    }

    // R7d (owner, 2026-12-07): the settings' backups section in parts under a line, the daily one with the same warning
    public function test_the_backup_settings_are_in_parts_and_the_daily_part_has_the_warning(): void
    {
        $html = $this->actingAs($this->admin())->get('/settings?section=backups')->assertOk()
            ->assertSeeInOrder(['id="part-daily"', 'Έντυπα ημερήσια αντίγραφα', 'id="part-daily-notice"',
                'Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος.',
                'id="s-dailyBackup"', 'id="s-dailyBackupTime"', 'id="s-dailyBackupKeepDays"',
                'settings-part-rule', 'id="part-full"', 'Πλήρη αντίγραφα', 'id="s-fullBackup"', 'id="s-restoreTestTime"',
                'settings-part-rule', 'id="part-common"', 'id="s-dailyBackupDir"', 'id="s-dailyBackupNotify"',
                // Z26: the working hours, with what they are for
                'settings-part-rule', 'id="part-hours"', 'Ωράριο λειτουργίας', 'id="part-hours-notice"', 'id="s-workDays"',
                'id="s-workStart"', 'id="s-workEnd"',
                // P21: the limits of the drives' free space
                'settings-part-rule', 'id="part-space"', 'Ελεύθερος χώρος', 'id="s-diskWarnPercent"', 'id="s-diskDangerPercent"',
                'id="settings-save"'], false)
            ->getContent();
        // a line between the parts, none above the first (the section's own line is there)
        $this->assertSame(4, substr_count($html, '<hr class="settings-part-rule'));
        // the other sections have no parts
        $this->get('/settings?section=trash')->assertOk()->assertDontSee('settings-part', false);
    }
}
