<?php

namespace Tests\Feature;

use App\Livewire\PrintPage;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\User;
use App\Services\Printing\PrintRange;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

/** R7: printing (protocol book, attachments, receipt) and the Excel export, rebuilt on the print layout. */
class PrintTest extends FeatureTestCase
{
    private function book(): void
    {
        $handler = User::factory()->writer()->inactive()->create(['name' => 'Ανενεργή Διεκπεραιώτρια']);
        $p = Protocol::factory()->number(5, 2026)->create([
            'protocoldate' => '2026-03-04', 'thema' => 'Αίτηση μετάθεσης', 'in_num' => 'Φ.12/345', 'in_date' => '2026-03-01',
            'in_topos_ekdosis' => 'Αθήνα', 'in_arxi_ekdosis' => 'Υπουργείο', 'in_paraliptis' => 'Διευθυντής', 'out_date' => '2026-03-10',
            'out_to' => 'Περιφέρεια', 'out_perilipsi' => 'Διαβιβαστικό', 'diekp_date' => '2026-03-11', 'fakelos' => 'Φ.1',
            'sxetiko' => '3/2026', 'paratiriseis' => 'Σημείωση <b>όχι html</b>',
        ]);
        ProtocolAssignment::create(['protocol_id' => $p->id, 'user_id' => $handler->id, 'type' => 'd']);
        Protocol::factory()->number(6, 2026)->create(['protocoldate' => '2026-03-20', 'thema' => 'Έκτο']);
        Protocol::factory()->number(1, 2025)->create(['protocoldate' => '2025-01-02', 'thema' => 'Περσινό']);
    }

    public function test_the_book_prints_the_chosen_year_with_dates_and_names(): void
    {
        $this->book();
        $this->actingAs($this->writer())->get('/printed?etosForMany=2026')->assertOk()
            ->assertSee('Πρωτόκολλο έτους 2026')->assertSee('2 πρωτόκολλα')
            ->assertSeeTextInOrder(['5', '04/03/2026', 'Φ.12/345/01/03/2026', '✧ Αθήνα', '✦ Υπουργείο', 'Αίτηση μετάθεσης', 'Διευθυντής',
                '10/03/2026', '✧ Περιφέρεια', 'Διαβιβαστικό', 'Ανενεργή Διεκπεραιώτρια', '✧ 11/03/2026', 'Φ.1', '✧ 3/2026', '✦ Σημείωση'])
            ->assertSee('Έκτο')->assertDontSee('Περσινό')
            ->assertSee('Σημείωση &lt;b&gt;όχι html&lt;/b&gt;', false)
            ->assertSee('13, 12')->assertDontSee('20260304')
            ->assertSee('Σύνολο: 2 πρωτόκολλα');
    }

    /**
     * R2s (owner, 2026-11-26): the printout restyled for paper: a sheet on screen, page numbers and the institution
     * with the title at each page's foot (CSS text, escaped as CSS: entities mean nothing inside <style>).
     */
    public function test_the_book_is_laid_out_for_paper(): void
    {
        $this->book();
        $this->setting('ipiresiasName', 'Σχολείο "Δοκιμών" </style><b>');
        $html = $this->actingAs($this->writer())->get('/printed?etosForMany=2026')->assertOk()->getContent();
        $this->assertStringContainsString('@bottom-right { content: "Σελίδα " counter(page) " από " counter(pages);', $html);
        $this->assertStringContainsString('@bottom-left { content: "Σχολείο \\"Δοκιμών\\" \\3c /style\\3e \\3c b\\3e  · Πρωτόκολλο έτους 2026";', $html);
        $this->assertStringNotContainsString('</style><b>', $html, 'the name cannot close the styles');
        $this->assertStringContainsString('<main class="sheet landscape">', $html);
        $this->assertStringContainsString('<span class="mk">✧</span> Αθήνα', $html);
        $this->assertSame(8, substr_count(substr($html, strpos($html, '<colgroup>'), 600), '<col '), 'a width for each of the 8 columns');
        $receipt = $this->actingAs($this->admin())->get('/receipt/'.\App\Models\Protocol::where('protocolnum', 5)->value('id'));
        $receipt->assertOk()->assertSee('<main class="sheet portrait">', false);
    }

    public function test_ranges_of_numbers_and_dates_and_several_years(): void
    {
        $this->book();
        $writer = $this->writer();
        $this->actingAs($writer)->get('/printed?etosForMany=2026&aponum=6')->assertSee('Έκτο')->assertDontSee('Αίτηση μετάθεσης');
        $this->actingAs($writer)->get('/printed?apoProtocolDate=1/1/25&eosProtocolDate=05/03/2026')
            ->assertSee('Περσινό')->assertSee('Αίτηση μετάθεσης')->assertDontSee('Έκτο')
            ->assertSee('1/2025');   // several years: the year beside the number
        $this->actingAs($writer)->post('/printed', ['etosForMany' => '2026', 'eosnum' => '5'])->assertOk()->assertDontSee('Έκτο');   // the old form's POST
        $this->actingAs($writer)->get('/printed')->assertRedirect('/print');
    }

    public function test_the_limit_is_said_not_hidden(): void
    {
        $this->book();
        config(['app.print_max_rows' => 1]);   // R6m: PRINT_MAX_ROWS
        $this->actingAs($this->writer())->get('/printed?etosForMany=2026')->assertSee('από 2: τα υπόλοιπα δεν χωρούν')->assertDontSee('Έκτο');
    }

    /** R7j (owner, 2026-12-22): how many protocols, chosen for one print; not saved, never above the measured ceiling */
    public function test_the_number_of_protocols_is_chosen_for_this_print(): void
    {
        $this->book();
        $writer = $this->writer();
        $this->actingAs($writer)->get('/printed?etosForMany=2026&max=1')->assertSee('από 2: τα υπόλοιπα δεν χωρούν στο όριο της εκτύπωσης')->assertDontSee('Έκτο');
        $this->actingAs($writer)->get('/printed?etosForMany=2026')->assertSee('Έκτο');   // the next one starts from the default
        foreach (['0', '-3', 'abc', '9999999999', '1.5'] as $bad) {
            $this->actingAs($writer)->get('/printed?etosForMany=2026&max='.$bad)->assertOk()->assertSee('Έκτο')->assertSee("Έως πόσα πρωτόκολλα «{$bad}»");
        }
        $this->actingAs($writer)->get('/printed?etosForMany=2026&max[]=1&perilipsi[]=x')->assertOk()->assertSee('Έκτο');

        $range = fn (array $in) => PrintRange::fromInput($in);
        $this->assertSame([5000, 5000, 5000], array_map(fn ($o) => $range([])->limit($o), ['book', 'attachments', 'xls']));
        $this->assertSame([8000, 6000, 6000], array_map(fn ($o) => $range(['max' => '900000'])->limit($o), ['book', 'attachments', 'xls']));
        config(['app.print_max_rows' => 20000]);   // the operator's own choice wins over the ceiling
        $this->assertSame(20000, $range(['max' => '900000'])->limit('xls'));

        config(['app.print_max_rows' => 1]);
        Livewire::actingAs($writer)->test(PrintPage::class)->assertSet('max', '1')->assertSet('summary', '500')
            ->set('year', '2026')->assertSee('Εκτυπώνονται τα πρώτα 1:')->assertSee('αλλάξτε το «Έως πόσα πρωτόκολλα»')->assertDontSee('Ρυθμίσεις)')
            ->set('max', '2')->assertDontSee('Εκτυπώνονται τα πρώτα')->assertSee('/printed?etosForMany=2026&amp;max=2', false)
            ->set('summary', 'all')->assertSee('perilipsi=all', false);
    }

    /** R7j (Codex review on #441): Excel may have fewer protocols than the printout: its button and the file say so */
    public function test_a_shorter_excel_says_so(): void
    {
        $this->book();
        $two = Protocol::where('etos', 2026)->get();
        $range = new class extends PrintRange {
            public function limit(string $output): int { return $output === 'xls' ? 1 : 2; }
        };
        $range->year = 2026;
        $data = ['range' => $range, 'total' => 2, 'handlers' => [], 'ignoredFilters' => []];
        $this->actingAs($this->writer());
        $this->assertStringContainsString('>Excel (τα πρώτα 1)</a>', view('printed', $data + ['protocols' => $two])->render());
        $this->assertStringContainsString('ΠΡΩΤΟΚΟΛΛΟ ΈΤΟΥΣ 2026 (ΤΑ ΠΡΩΤΑ 1 ΑΠΟ 2)', view('printedXls', $data + ['protocols' => $two->take(1)])->render());
        $this->assertStringNotContainsString('ΤΑ ΠΡΩΤΑ', view('printedXls', $data + ['protocols' => $two])->render());
        $this->get('/printed?etosForMany=2026')->assertSee('>Excel</a>', false);
    }

    /** R7j: the summaries, incoming and outgoing, as long as chosen on the printouts; whole in Excel */
    public function test_the_length_of_the_summaries_is_chosen_for_this_print(): void
    {
        $p = Protocol::factory()->number(7, 2026)->create(['in_perilipsi' => str_repeat('α', 700), 'out_perilipsi' => str_repeat('β', 700)]);
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'α.pdf']);
        Protocol::factory()->number(8, 2026)->create(['in_perilipsi' => str_repeat('γ', 250)]);
        $writer = $this->writer();
        foreach (['/printed', '/printedAttachments'] as $page) {
            foreach (['' => 499, '&perilipsi=500' => 499, '&perilipsi=250' => 249, '&perilipsi=77' => 499] as $choice => $length) {
                $html = $this->actingAs($writer)->get("$page?etosForMany=2026$choice")->assertOk()->getContent();
                foreach (['α', 'β'] as $letter) {
                    $this->assertMatchesRegularExpression("~(?<!$letter)$letter{{$length}}…~u", $html, "$page $choice");
                }
            }
            $this->actingAs($writer)->get("$page?etosForMany=2026&perilipsi=all")->assertSee(str_repeat('α', 700))->assertSee(str_repeat('β', 700));
        }
        $this->actingAs($writer)->get('/printed?etosForMany=2026&perilipsi=250')->assertSee(str_repeat('γ', 250))->assertDontSee('γ…');
        $this->actingAs($writer)->get('/printed?etosForMany=2026&perilipsi=77')->assertSee('Περίληψη «77»');
        // the printout's own Excel button keeps the choices; Excel has every summary whole
        $this->actingAs($writer)->get('/printed?etosForMany=2026&perilipsi=250&max=9')->assertSee('max=9&amp;perilipsi=250&amp;target=xls', false);
        Excel::fake();
        $this->actingAs($writer)->get('/printed?etosForMany=2026&perilipsi=250&target=xls');
        Excel::matchByRegex();
        Excel::assertDownloaded('/xlsx$/', fn (\App\Exports\ProtocolExport $export) => str_contains($export->view()->render(), str_repeat('α', 700)));
    }

    public function test_excel_export(): void
    {
        $this->book();
        Excel::fake();
        $this->actingAs($this->writer())->get('/printed?etosForMany=2026&target=xls');
        Excel::matchByRegex();
        Excel::assertDownloaded('/πρωτόκολλο έτους 2026 - \d{8}-\d{6}\.xlsx$/u', function (\App\Exports\ProtocolExport $export) {
            $html = $export->view()->render();
            return str_contains($html, '04/03/2026') && str_contains($html, 'Ανενεργή Διεκπεραιώτρια') && ! str_contains($html, 'Περσινό');
        });
    }

    public function test_attachments_print_lists_every_file_with_its_own_keep_and_expiry(): void
    {
        $p = Protocol::factory()->number(9, 2026)->create(['thema' => 'Με δύο αρχεία', 'fakelos' => 'Φ.1']);
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'πρώτο.pdf', 'keep' => 5, 'expires' => 20310101]);
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'δεύτερο.pdf', 'keep' => 'Μόνιμα', 'expires' => null]);
        Protocol::factory()->number(10, 2026)->create(['thema' => 'Χωρίς αρχεία']);

        $this->actingAs($this->writer())->get('/printedAttachments?etosForMany=2026')->assertOk()
            ->assertSeeInOrder(['Με δύο αρχεία', 'πρώτο.pdf', '5 έτη', '01/01/2031', 'δεύτερο.pdf', 'Μόνιμα'])
            ->assertDontSee('Χωρίς αρχεία');
        $this->actingAs($this->reader())->get('/printedAttachments?etosForMany=2026')->assertRedirect();   // writers only, as before
    }

    public function test_the_print_page_counts_before_printing(): void
    {
        $this->book();
        Livewire::actingAs($this->writer())->test(PrintPage::class)
            ->set('year', '2026')->assertSee('2 πρωτόκολλα (έτους 2026).')->assertSee('/printed?etosForMany=2026', false)
            ->set('from', 'abc')->assertSee('Από αριθμό «abc»')
            ->set('from', '')->set('year', '')->assertSee('Συμπληρώστε έτος')
            ->set('year', '2030')->assertSee('Κανένα πρωτόκολλο');
        Livewire::actingAs($this->reader())->test(PrintPage::class, ['mode' => 'attachments'])->assertSet('mode', 'book');
        $this->actingAs($this->admin())->get('/print')->assertOk()->assertSee('Βιβλίο πρωτοκόλλου');
        $this->actingAs($this->admin())->get('/printAttachments')->assertOk()->assertSee('Συνημμένα αρχεία');
    }

    public function test_the_receipt(): void
    {
        $p = Protocol::factory()->number(12, 2026)->create(['protocoldate' => '2026-05-06', 'thema' => 'Θέμα απόδειξης']);
        $this->actingAs($this->writer())->get('/receipt/'.$p->id)->assertOk()
            ->assertSee('Απόδειξη καταχώρισης')->assertSee('12/2026')->assertSee('06/05/2026')->assertSee('Θέμα απόδειξης');

        // R2v (owner, 2026-11-27): restyled: the number and the date in the box, the details filled in (only those), a
        // place to sign and stamp; text from the protocol stays text
        $q = Protocol::factory()->number(13, 2026)->create(['protocoldate' => '2026-05-07', 'thema' => '<b>Αίτηση</b> & δικαιολογητικά',
            'in_arxi_ekdosis' => 'Γιάννης Παπαδόπουλος', 'in_num' => '45', 'in_date' => '2026-05-05', 'fakelos' => 'Φ.1', 'in_topos_ekdosis' => '']);
        $html = $this->actingAs($this->writer())->get('/receipt/'.$q->id)->assertOk()->getContent();
        $this->assertStringContainsString('<main class="sheet portrait">', $html);
        $this->assertMatchesRegularExpression('~id="receipt-number">13/2026</span>~', $html);
        $this->assertMatchesRegularExpression('~id="receipt-date">07/05/2026</span>~', $html);
        $this->assertStringContainsString('&lt;b&gt;Αίτηση&lt;/b&gt; &amp; δικαιολογητικά', $html);
        $this->assertStringNotContainsString('<b>Αίτηση</b>', $html);
        foreach (['Αρχή έκδοσης</th><td>Γιάννης Παπαδόπουλος', 'Αρ./Ημ. εισερχομένου</th><td>45 / 05/05/2026', 'Φάκελος</th><td>Φ.1'] as $row) {
            $this->assertStringContainsString($row, $html);
        }
        $this->assertStringNotContainsString('Τόπος έκδοσης', $html, 'an empty detail is left out');
        $this->assertStringContainsString('Ο/Η παραλαβών/ούσα', $html);
        $this->assertStringContainsString('class="stamp">Σφραγίδα', $html);
    }

    public function test_range_rules(): void
    {
        $r = PrintRange::fromInput(['etosForMany' => '2026', 'aponum' => '1x', 'apoProtocolDate' => '31/02/2026', 'eosProtocolDate' => '9/4/26']);
        $this->assertSame(2026, $r->year);
        $this->assertNull($r->from);
        $this->assertSame(['Από αριθμό «1x»', 'Από ημ/νία «31/02/2026»'], $r->ignored);
        $this->assertSame('2026-04-09', $r->toDate->toDateString());
        $this->assertTrue(PrintRange::fromInput([])->isEmpty());
    }
}
