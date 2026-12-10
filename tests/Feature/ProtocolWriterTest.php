<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Services\Protocols\ProtocolWriter;
use App\Support\TextInput;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * R1a: saving a protocol through App\Services\Protocols\ProtocolWriter (the legacy form posts to it too).
 */
class ProtocolWriterTest extends FeatureTestCase
{
    /** What users type that broke or could break something: SQL/LIKE/HTML/JS characters, Greek, emoji. */
    public const FUZZ = [
        'Θέμα -- με παύλες --',
        "Ν' Αθηνών \"εισαγωγικά\" ; DROP TABLE protocols; --",
        '50% έκπτωση _και_ \\ ανάποδη κάθετος',
        '<script>alert(1)</script> & <b>έντονα</b> &amp;',
        'Emoji 📎✅ 👩‍💼 και τόνοι: άέήίόύώ ϊϋΐΰ',
        "'); alert('x'); //",
    ];

    private function writer_(): ProtocolWriter
    {
        return app(ProtocolWriter::class);
    }

    public function test_special_characters_round_trip_in_every_text_field(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $fields = ['thema', 'in_num', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis', 'in_perilipsi',
            'out_to', 'out_perilipsi', 'paratiriseis'];
        foreach (self::FUZZ as $i => $text) {
            $input = $this->protocolForm(['in_date' => '01/02/2026', 'out_date' => '02/02/2026']);
            foreach ($fields as $f) {
                $input[$f] = $text;
            }
            $input['keywords'] = $text;
            $p = $this->writer_()->create($admin, $input)->protocol;
            foreach ($fields as $f) {
                $this->assertSame($text, DB::table('protocols')->where('id', $p->id)->value($f), "$f, case $i");
            }
        }
    }

    public function test_special_characters_are_shown_escaped_in_form_list_and_search(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $text = '<script>alert(1)</script> -- Ν\' Αθηνών & 50%';
        $p = $this->writer_()->create($admin, $this->protocolForm(['thema' => $text]))->protocol;
        $escaped = e($text);

        $this->actingAs($admin)->get("/home/{$p->id}")->assertOk()->assertSee($escaped, false)->assertDontSee('<script>alert(1)', false);
        $this->actingAs($admin)->get('/home/list')->assertOk()->assertSee($escaped, false)->assertDontSee('<script>alert(1)', false);
        // search results printed the value and the term raw before R1a
        $this->actingAs($admin)->get('/find?' . http_build_query(['s' => 1, 'year' => '', 't' => ['thema' => '<script>']]))
            ->assertOk()->assertDontSee('<script>alert(1)', false)
            ->assertSee('<mark><strong>&lt;script&gt;</strong></mark>alert(1)', false);
    }

    public function test_text_input_removes_only_invisible_or_broken_characters(): void
    {
        $this->assertSame('Θέμα -- "α" & β', TextInput::clean("\u{FEFF}  Θέμα -- \"α\" & β\u{200B}\u{00A0} "));
        $this->assertSame('γραμμή 1 γραμμή 2', TextInput::clean("γραμμή 1\r\nγραμμή 2"));
        $this->assertSame("γραμμή 1\nγραμμή 2\tτέλος", TextInput::clean("γραμμή 1\r\nγραμμή 2\tτέλος\x07", multiline: true));
        $this->assertSame("ά", TextInput::clean("α\u{0301}"), 'NFC: letter + accent becomes one letter');
        $this->assertSame('👩‍💼', TextInput::clean('👩‍💼'), 'emoji sequences keep their joiner');
        // Z35 (P2, P5): the bidi controls and marks, which reorder a text on screen («Report<RLO>cod.pdf» read as
        // «Reportfdp.doc»), go too; Greek text and its spaces stay
        $this->assertSame('Αίτηση exe.pdf άδειας', TextInput::clean("Αίτηση\u{202E} exe.pdf\u{202C} \u{200E}άδειας\u{200F}\u{061C}"));
        $this->assertSame('α β γ δ', TextInput::clean("\u{202A}α\u{202B} β\u{202D} \u{2066}γ\u{2067} \u{2068}δ\u{2069}\u{2061}"));
        $this->assertSame('ab', TextInput::clean("a\xC3b"), 'invalid UTF-8 removed');
        $this->assertNull(TextInput::clean(" \u{00A0}\t"));
        $this->assertSame('α, β, γ', TextInput::list('α,β ,, γ,'));
    }

    /** Before R1a: the select is disabled for writers, so nothing was posted and saving emptied the assignments. */
    public function test_a_writer_saving_keeps_the_assignments(): void
    {
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        [$writer, $handler, $reader] = [$this->writer(), $this->writer(), $this->reader()];
        $p = Protocol::factory()->number(1)->assignedTo($handler, $reader)->create(['user_id' => $writer->id, 'diekp_eos' => 20261231]);

        $this->saveProtocol($writer, ['protocolnum' => 1, 'etos' => $p->etos, 'thema' => 'Αλλαγμένο θέμα', 'diekp_eos' => ''], $p);

        $p->refresh();
        $this->assertSame('Αλλαγμένο θέμα', $p->thema);
        $this->assertSame("d{$handler->id},e{$reader->id}", $p->diekperaiosi, 'assignments kept');
        $this->assertSame('2026-12-31', $p->diekp_eos->toDateString(), 'deadline kept (only assigners change it)');
    }

    public function test_locked_parts_keep_their_stored_values_whatever_is_posted(): void
    {
        $this->setting('protocolValidate', 0);   // number and date stay locked for writers anyway
        [$creator, $handler] = [$this->writer(), $this->writer()];
        $p = Protocol::factory()->number(7)->assignedTo($handler)->create([
            'user_id' => $creator->id, 'thema' => 'Αρχικό', 'in_num' => '12/3', 'protocoldate' => 20260105, 'fakelos' => 'Φ.1',
        ]);

        // the handler may change only the outgoing part and the done date; number and date never
        $this->writer_()->update($handler, $p, $this->protocolForm([
            'protocolnum' => 99, 'etos' => 2020, 'protocoldate' => '01/01/2020', 'thema' => 'Άλλο', 'in_num' => 'Άλλο',
            'out_to' => 'Δήμος', 'out_date' => '06/01/2026', 'diekp_date' => '06/01/2026', 'diekperaiosi' => [],
        ]));

        $p->refresh();
        $this->assertSame([7, 2026, '2026-01-05', 'Αρχικό', '12/3', 'Δήμος', '2026-01-06'],
            [$p->protocolnum, $p->etos, $p->protocoldate->toDateString(), $p->thema, $p->in_num, $p->out_to, $p->diekp_date->toDateString()]);
        $this->assertSame("d{$handler->id}", $p->diekperaiosi);
    }

    public function test_writer_outside_the_time_limit_can_not_save(): void
    {
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 10);
        $writer = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $writer->id]);
        DB::table('protocols')->where('id', $p->id)->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $this->assertSaveForbidden(fn () => $this->saveProtocol($writer, ['protocolnum' => 1, 'thema' => 'Αργά'], $p));
        $this->assertNotSame('Αργά', $p->fresh()->thema);
    }

    public function test_manual_number_held_by_a_placeholder_needs_confirmation_then_replaces_it(): void
    {
        $this->setting('protocolValidate', 0);
        [$admin, $handler] = [$this->admin(), $this->writer()];
        $holder = Protocol::factory()->number(5)->placeholder()->create();
        $input = $this->protocolForm(['protocolnum' => 5, 'protocolnum_proposed' => 6, 'thema' => 'Πραγματικό', 'diekperaiosi' => ["d{$handler->id}"]]);

        try {
            $this->writer_()->create($admin, $input);
            $this->fail('confirmation expected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('replace_placeholder', $e->errors());
            $this->assertStringContainsString('ΕΛΕΥΘΕΡΟ', $e->errors()['protocolnum'][0]);
        }
        $this->assertSame('ΕΛΕΥΘΕΡΟ', $holder->fresh()->thema);

        $result = $this->writer_()->create($admin, $input + ['replace_placeholder' => '1']);

        $this->assertTrue($result->replacedPlaceholder);
        $this->assertSame($holder->id, $result->protocol->id, 'same row: number and year stay');
        $this->assertSame(1, Protocol::count());
        $this->assertSame(['Πραγματικό', $admin->id, "d{$handler->id}"], [$result->protocol->thema, $result->protocol->user_id, $result->protocol->diekperaiosi]);
    }

    public function test_placeholder_form_flow_shows_the_confirmation_box(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        Protocol::factory()->number(5)->placeholder()->create();

        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\ProtocolForm::class)   // R1b form
            ->set('form.protocolnum', '5')->set('form.thema', 'Νέο')->set('form.fakelos', 'Φ.1')
            ->assertSee('Κρατημένος ως «ΕΛΕΥΘΕΡΟ»')->assertSee('id="f-replace"', false)
            ->call('save')->assertHasErrors(['protocolnum', 'replace_placeholder'])
            ->assertSet('form.thema', 'Νέο')
            ->set('replacePlaceholder', true)->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(['Νέο'], Protocol::where('protocolnum', 5)->pluck('thema')->all());
    }

    public function test_a_real_protocol_or_a_placeholder_with_attachments_is_never_replaced(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        Protocol::factory()->number(5)->create(['thema' => 'Κανονικό']);
        $withFile = Protocol::factory()->number(6)->placeholder()->create();
        Attachment::factory()->create(['protocol_id' => $withFile->id]);

        foreach ([5 => 'υπάρχει ήδη', 6 => 'έχει συνημμένα'] as $num => $why) {
            try {
                $this->writer_()->create($admin, $this->protocolForm(['protocolnum' => $num, 'protocolnum_proposed' => 9, 'replace_placeholder' => '1']));
                $this->fail("number $num must not be replaced");
            } catch (ValidationException $e) {
                $this->assertStringContainsString($why, $e->errors()['protocolnum'][0]);
            }
        }
        $this->assertSame(['Κανονικό', 'ΕΛΕΥΘΕΡΟ'], Protocol::orderBy('protocolnum')->pluck('thema')->all());
    }

    public function test_copy_keeps_the_date_when_the_user_may_set_it(): void
    {
        $p = Protocol::factory()->number(3)->onDate((now()->year) . '0105')->create();
        $original = '05/01/' . now()->year;

        $this->setting('protocolValidate', 0);
        $this->actingAs($this->admin())->get("/home/{$p->id}/1")->assertOk()->assertSee('value="' . $original . '"', false);

        $this->setting('protocolValidate', 1);
        $writer = $this->writer();
        $this->actingAs($writer)->get("/home/{$p->id}/1")->assertOk()->assertDontSee('value="' . $original . '"', false);
        $this->setting('allowWriterChangeDate', 1);
        $this->actingAs($writer)->get("/home/{$p->id}/1")->assertOk()->assertSee('value="' . $original . '"', false);
    }

    public function test_file_that_can_not_be_stored_is_reported_and_not_recorded(): void
    {
        $this->setting('protocolValidate', 0);
        Storage::put('arxeio/Φ.9', 'a file where the folder should be');   // the folder can't be created

        $result = $this->writer_()->create($this->admin(), $this->protocolForm(['fakelos' => 'Φ.9']),
            [['file' => UploadedFile::fake()->createWithContent('Έγγραφο.pdf', '%PDF-1.4'), 'ada' => null]]);

        $this->assertSame(0, Attachment::count(), 'before R1a: a row with an empty path');
        $this->assertSame(['Το αρχείο «Έγγραφο.pdf» δεν αποθηκεύτηκε. Επισυνάψτε το ξανά.'], $result->warnings);
    }

    public function test_changing_the_folder_moves_the_files(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('α.pdf', 'A'), 'ada' => null]])->protocol;
        $old = $p->attachments()->value('savedPath');

        $this->writer_()->update($admin, $p, $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.10']));

        $new = $p->attachments()->value('savedPath');
        $this->assertStringStartsWith('arxeio/Φ.10/', $new);
        Storage::assertMissing($old);
        $this->assertSame('A', Storage::get($new));
    }

    /**
     * Z33 (C7): a file uploaded again under the same name replaces the protocol's own file (R4f) and keeps its one row,
     * also when the new upload has no ΑΔΑ or another type. Before Z33 a second row pointed to the same file, and deleting
     * that «duplicate» took the file from the first row.
     */
    public function test_a_file_uploaded_again_under_its_name_keeps_one_row(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('Απόφαση.pdf', "%PDF-1.4\nΠΡΩΤΗ"), 'ada' => 'ΨΑΒΓ46ΜΤΛΗ-Χ1Δ']])->protocol;
        $row = $p->attachments()->sole();
        $input = $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.1']);

        // the corrected decision, without the ΑΔΑ typed again
        $this->writer_()->update($admin, $p->fresh(), $input,
            [['file' => UploadedFile::fake()->createWithContent('Απόφαση.pdf', "%PDF-1.4\nΔΕΥΤΕΡΗ"), 'ada' => '']]);
        $this->assertSame(1, Attachment::count(), 'before Z33 a second row with the same file');
        $this->assertSame([$row->id, 'ΨΑΒΓ46ΜΤΛΗ-Χ1Δ'], [$p->attachments()->sole()->id, $p->attachments()->sole()->ada]);
        $this->assertSame("%PDF-1.4\nΔΕΥΤΕΡΗ", Storage::get($row->savedPath));

        // the stored one sniffed as another type (a file re-saved by another program), a new ΑΔΑ typed: still the one
        // row, with the new values
        DB::table('attachments')->where('id', $row->id)->update(['mimeType' => 'application/octet-stream']);
        $this->writer_()->update($admin, $p->fresh(), $input,
            [['file' => UploadedFile::fake()->createWithContent('Απόφαση.pdf', "%PDF-1.4
ΤΡΙΤΗ"), 'ada' => 'ΩΩΩΩ46ΜΤΛΗ-ΑΑΑ']]);
        $a = $p->attachments()->sole();
        $this->assertSame([$row->id, 'ΩΩΩΩ46ΜΤΛΗ-ΑΑΑ', 'application/pdf'], [$a->id, $a->ada, $a->mimeType]);

        // deleting it leaves no other row pointing at a missing file
        $this->writer_()->removeAttachment($admin, $a);
        $this->assertSame(0, Attachment::count());
    }

    /**
     * Z33 (C35): a row changes folder only once its file has moved, as a folder merge does. A file missing from the disk
     * keeps its path (the same name in the new folder can be another protocol's file), and a move that fails leaves
     * the row where the file still is, with a warning.
     */
    public function test_changing_the_folder_repoints_a_row_only_when_its_file_moved(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('έκθεση.pdf', 'ΔΙΚΟ ΤΟΥ'), 'ada' => null]])->protocol;
        $old = $p->attachments()->value('savedPath');
        Storage::delete($old);                                                     // removed outside the application
        $other = 'arxeio/Φ.2/' . basename($old);
        Storage::put($other, 'ΑΛΛΟΥ ΠΡΩΤΟΚΟΛΛΟΥ');                                  // the same name, another protocol's file

        $this->writer_()->update($admin, $p->fresh(), $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.2']));
        $this->assertSame($old, $p->attachments()->value('savedPath'), 'before Z33 it pointed at the other protocol\'s file');
        $this->assertSame('ΑΛΛΟΥ ΠΡΩΤΟΚΟΛΛΟΥ', Storage::get($other));

        // the new folder can not be made: the move fails and the row stays with its file
        $q = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('έκθεση.pdf', 'ΔΙΚΟ ΤΟΥ'), 'ada' => null]])->protocol;
        $old = $q->attachments()->value('savedPath');
        Storage::put('arxeio/Φ.3', 'a file where the folder should be');
        $result = $this->writer_()->update($admin, $q->fresh(), $this->protocolForm(['protocolnum' => $q->protocolnum, 'etos' => $q->etos, 'fakelos' => 'Φ.3']));
        $this->assertSame($old, $q->attachments()->value('savedPath'), 'before Z33 it pointed where no file was written');
        $this->assertSame('ΔΙΚΟ ΤΟΥ', Storage::get($old));
        $this->assertSame(['Το αρχείο «έκθεση.pdf» έμεινε στον παλιό φάκελο: δεν μετακινήθηκε.'], $result->warnings);
    }

    /**
     * Z33 (R9): old rows of two protocols can share one file (5/2025 and 5/2026 of one date and folder, before Z17b;
     * as in the trash, C33). A folder change of one protocol copies such a file, so the other protocol keeps it; two
     * rows of the same protocol on one file (old duplicates, C7) both follow it.
     */
    public function test_changing_the_folder_leaves_a_shared_file_to_the_other_protocol(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('απόφαση.pdf', 'ΚΟΙΝΟ'), 'ada' => null]])->protocol;
        $path = $p->attachments()->value('savedPath');
        $dup = Attachment::create(['protocol_id' => $p->id, 'name' => 'απόφαση.pdf', 'savedPath' => $path]);   // its own old duplicate
        $other = Protocol::factory()->number(50)->create(['fakelos' => 'Φ.1']);
        $b = Attachment::create(['protocol_id' => $other->id, 'name' => 'απόφαση.pdf', 'savedPath' => $path]);

        $result = $this->writer_()->update($admin, $p->fresh(), $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.2']));

        $new = 'arxeio/Φ.2/' . basename($path);
        $this->assertSame([], $result->warnings);
        $this->assertSame([$new, $new], $p->attachments()->orderBy('id')->pluck('savedPath')->all(), 'since C35 the duplicate stayed on the old path');
        $this->assertSame($path, $b->fresh()->savedPath);
        $this->assertSame('ΚΟΙΝΟ', Storage::get($path), 'before Z33 it was moved away from the other protocol\'s row');
        $this->assertSame('ΚΟΙΝΟ', Storage::get($new));

        // the other protocol, alone on it now, moves it
        $this->writer_()->update($admin, $other->fresh(), $this->protocolForm(['protocolnum' => 50, 'etos' => $other->etos, 'fakelos' => 'Φ.3']));
        $this->assertSame('arxeio/Φ.3/' . basename($path), $b->fresh()->savedPath);
        Storage::assertMissing($path);
        $this->assertSame([$new, $new], $p->attachments()->orderBy('id')->pluck('savedPath')->all());
    }

    public function test_folder_can_not_lead_out_of_the_archive(): void
    {
        $this->setting('protocolValidate', 0);
        foreach (['../../etc', 'Φ.1/../../x', '/abs', 'a\\b'] as $bad) {
            try {
                $this->writer_()->create($this->admin(), $this->protocolForm(['fakelos' => $bad]));
                $this->fail("accepted $bad");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('fakelos', $e->errors());
            }
        }
        $this->assertSame(0, Protocol::count());
    }

    public function test_assignment_emails_go_only_to_users_added_by_this_save(): void
    {
        $this->setting('sendEmailOnDiekperaiosiChange', 1);
        [$assigner, $a, $b] = [$this->assigner(), $this->writer(), $this->reader()];

        $p = $this->writer_()->create($assigner, $this->protocolForm(['diekperaiosi' => ["d{$a->id}"]]))->protocol;
        $this->assertSame([$a->email], $this->sentMails('intra-mail')->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all());

        $result = $this->writer_()->update($assigner, $p->fresh(), $this->protocolForm([
            'protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'diekperaiosi' => ["d{$a->id}", "e{$b->id}"],
        ]));

        $this->assertCount(2, $this->sentMails('intra-mail'));
        $this->assertSame($b->email, $this->sentMails('intra-mail')->last()->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(["Στάλθηκε email ενημέρωσης στον {$b->name}."], $result->messages);
        $this->assertStringContainsString("email ενημέρωσης σε {$b->name}", $p->fresh()->paratiriseis);
    }

    public function test_unknown_users_can_not_be_assigned(): void
    {
        try {
            $this->writer_()->create($this->assigner(), $this->protocolForm(['diekperaiosi' => ['d999999']]));
            $this->fail('unknown user accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('diekperaiosi', $e->errors());
        }
        $this->assertSame(0, ProtocolAssignment::count());
    }

    /** Review of R1a: an old assignment to a user deleted since (kept, D02) must not block the others' saves. */
    public function test_assignment_to_a_deleted_user_does_not_block_saving(): void
    {
        $this->setting('protocolValidate', 0);
        $handler = $this->writer();
        $p = Protocol::factory()->number(1)->assignedTo($handler)->create();
        ProtocolAssignment::create(['protocol_id' => $p->id, 'user_id' => 999999, 'type' => 'e']);

        $this->writer_()->update($handler, $p->fresh(), $this->protocolForm(['out_to' => 'Δήμος', 'out_date' => '06/01/2026']));

        $this->assertSame('Δήμος', $p->fresh()->out_to);
        $this->assertSame("d{$handler->id},e999999", $p->fresh()->diekperaiosi, 'kept as it was');
    }

    /** Review of R1a: the number and year are checked as typed, before becoming integers. */
    public function test_number_and_year_must_be_whole_numbers_as_typed(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = Protocol::factory()->number(3)->create();
        foreach ([['protocolnum' => '12.5'], ['protocolnum' => '12', 'etos' => '2026x'], ['protocolnum' => '1e2']] as $bad) {
            try {
                $this->writer_()->create($admin, $this->protocolForm($bad + ['protocolnum_proposed' => '4']));
                $this->fail('accepted ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty(array_intersect(['protocolnum', 'etos'], array_keys($e->errors())));
            }
            try {
                $this->writer_()->update($admin, $p->fresh(), $this->protocolForm($bad + ['etos' => $bad['etos'] ?? (string) $p->etos]));
                $this->fail('update accepted ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty(array_intersect(['protocolnum', 'etos'], array_keys($e->errors())));
            }
        }
        $this->assertSame([3], Protocol::pluck('protocolnum')->all());
    }

    /** Review of R1a: after the protocol is saved, a failure is a warning on it, never "register it again". */
    public function test_failure_after_saving_leads_to_the_saved_protocol_with_a_warning(): void
    {
        Attachment::creating(fn () => throw new \RuntimeException('disk full'));

        $result = $this->saveProtocol($this->writer(), ['ada1' => 'ΑΔΑ-1']);

        $p = Protocol::firstOrFail();
        $this->assertSame($p->id, $result->protocol->id, 'the saved protocol, not «register it again»');
        $this->assertStringContainsString('Το πρωτόκολλο αποθηκεύτηκε', implode(' ', $result->warnings));
        $this->assertSame(1, Protocol::count());
    }

    public function test_ada_longer_than_its_column_is_refused_before_saving(): void
    {
        try {
            $this->writer_()->create($this->writer(), $this->protocolForm(), [['file' => null, 'ada' => str_repeat('Α', 256)]]);
            $this->fail('accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ada', $e->errors());
        }
        $this->assertSame(0, Protocol::count());
    }

    /** R1u (owner, 2026-12-02): a new protocol needs a subject, with the checks on or off (R1v: the setting that allowed it is gone) */
    public function test_a_new_empty_protocol_is_refused(): void
    {
        $writer = $this->writer();
        foreach ([0, 1] as $checks) {
            $this->setting('protocolValidate', $checks);
            try {
                $this->writer_()->create($writer, $this->protocolForm(['thema' => '']));
                $this->fail('empty protocol accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('thema', $e->errors());
            }
        }
        $this->assertSame(0, Protocol::count());
    }

    public function test_texts_longer_than_their_column_are_refused_with_a_message(): void
    {
        try {
            $this->writer_()->create($this->writer(), $this->protocolForm(['in_num' => str_repeat('α', 256), 'thema' => str_repeat('β', Protocol::LONG_TEXT_MAX + 1)]));
            $this->fail('too long accepted');
        } catch (ValidationException $e) {
            $this->assertSame(['in_num', 'thema'], array_values(array_intersect(['in_num', 'thema'], array_keys($e->errors()))));
        }
    }

    /**
     * Z33 (C38): Παρατηρήσεις takes up to 1,000,000 characters on every installation. On a fresh one the column was
     * TEXT (64 KB, about 32,000 Greek letters; only a database converted from the old utf8 one had MEDIUMTEXT), so a
     * longer text was an SQL error page instead of being saved.
     */
    public function test_long_notes_are_saved_on_a_fresh_installation_too(): void
    {
        $notes = str_repeat('Παρατήρηση ', 4000);   // 44,000 Greek characters, about 84 KB

        $result = $this->writer_()->create($this->writer(), $this->protocolForm(['thema' => 'μεγάλες παρατηρήσεις', 'paratiriseis' => $notes]));

        $this->assertSame(trim($notes), $result->protocol->fresh()->paratiriseis);
    }

    /**
     * Z40 (owner, 2026-12-10: «both seem kind of serious»): Linux tells «Report.pdf» from «report.pdf», Windows does not.
     * Two such files in one folder were two files here and one on a Windows disk (a copy overwrote one with the other).
     * No two stored names in a folder differ only in capitals (Greek too, final ς as σ): a second one is «name (2).ext»,
     * as the export to folders writes it; uploading the protocol's own file again in other capitals replaces it (R4f),
     * where before it wrote a second file that no row pointed to and left the row on the old one.
     */
    public function test_no_two_stored_names_in_a_folder_differ_only_in_capitals(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $fold = fn (string $path) => mb_convert_case($path, MB_CASE_UPPER_SIMPLE, 'UTF-8');
        $unique = function () use ($fold) {
            $all = Storage::allFiles('arxeio');
            $this->assertSame(count($all), count(array_unique(array_map($fold, $all))), implode(' | ', $all));
        };

        // two in one save
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']), [
            ['file' => UploadedFile::fake()->createWithContent('Report.pdf', "%PDF-1.4\nA")],
            ['file' => UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\nB")],
            ['file' => UploadedFile::fake()->createWithContent('Απόφαση τελικός.pdf', "%PDF-1.4\nC")],
            ['file' => UploadedFile::fake()->createWithContent('ΑΠΌΦΑΣΗ ΤΕΛΙΚΌΣ.pdf', "%PDF-1.4\nD")],
        ])->protocol;
        $this->assertSame(4, $p->attachments()->count());
        $unique();
        $first = $p->attachments()->get()->sole(fn ($a) => $a->name === 'Report.pdf');   // the column ignores capitals

        // the protocol's own file again, in other capitals: replaces it, one row, no file left over
        $input = $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.1']);
        $this->writer_()->update($admin, $p->fresh(), $input, [['file' => UploadedFile::fake()->createWithContent('REPORT.pdf', "%PDF-1.4\nE")]]);
        $this->assertSame(4, $p->attachments()->count());
        $this->assertSame("%PDF-1.4\nE", Storage::get($first->fresh()->savedPath));
        $this->assertCount(4, Storage::allFiles('arxeio'), 'no second file that no row points to');
        $unique();

        // «Report.pdf» trashed; «rEpOrT.pdf» uploaded is the same name as the live «report.pdf» on Windows: it replaces
        // that one (R4f, found by its name: Codex review on #353); the trashed one, restored, comes back next to it
        $b = $p->attachments()->get()->sole(fn ($a) => $a->name === 'report.pdf');
        app(\App\Services\Attachments\Trash::class)->trash($first->fresh(), $admin);
        $this->writer_()->update($admin, $p->fresh(), $input, [['file' => UploadedFile::fake()->createWithContent('rEpOrT.pdf', "%PDF-1.4\nF")]]);
        $this->assertSame(3, $p->attachments()->count(), 'no new row');
        $this->assertSame("%PDF-1.4\nF", Storage::get($b->fresh()->savedPath));
        $this->assertTrue(app(\App\Services\Attachments\Trash::class)->restore($first->fresh()));
        $unique();
        $this->assertSame("%PDF-1.4\nE", Storage::get($first->fresh()->savedPath));
    }

    /**
     * Z40: Windows refuses a path longer than 260 characters (Explorer, copy, older programs). A copy of the files to
     * «D:\protocol-backups\…» could not be made. A stored path (folder + name) keeps to FileNames::PORTABLE_PATH_CHARS,
     * which leaves room for the folder copied into; the name shown in the application stays whole.
     */
    public function test_a_stored_path_leaves_room_for_the_folder_it_is_copied_into(): void
    {
        $this->setting('protocolValidate', 0);
        $name = str_repeat('Πρόσκληση σε επιμορφωτική ημερίδα ', 6).'.pdf';   // 208 characters
        $p = $this->writer_()->create($this->admin(), $this->protocolForm(['fakelos' => 'Φ.1']), [
            ['file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nA")],
            ['file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nB")],
        ])->protocol;
        foreach ($p->attachments as $a) {
            $this->assertLessThanOrEqual(\App\Support\FileNames::PORTABLE_PATH_CHARS, mb_strlen($a->savedPath), $a->savedPath);
            $this->assertStringEndsWith('.pdf', $a->savedPath);
            $this->assertSame(\App\Support\FileNames::clean($name), $a->name, 'the name shown stays whole');
        }
        $this->assertCount(2, array_unique($p->attachments->pluck('savedPath')->all()));
    }

    /**
     * Codex review on #353: a file stored before Z40 under a path over 160 characters is still the protocol's own file
     * when uploaded again under its name: it is replaced (R4f), not kept next to a second, shorter copy.
     */
    public function test_a_file_stored_before_the_shorter_paths_is_still_replaced(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = $this->writer_()->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']))->protocol;
        $name = str_repeat('a', 180).'.pdf';
        $prefix = $p->protocolnum.'-'.$p->dateOf('protocoldate')->format('Ymd').'_';   // as ProtocolWriter names it
        $old = 'arxeio/Φ.1/'.\App\Support\FileNames::fit($prefix, $name, 'arxeio/Φ.1', \App\Support\FileNames::MAX_PATH_CHARS, false);
        $this->assertGreaterThan(\App\Support\FileNames::PORTABLE_PATH_CHARS, mb_strlen($old));
        Storage::put($old, "%PDF-1.4\nOLD");
        $row = Attachment::create(['protocol_id' => $p->id, 'name' => $name, 'mimeType' => 'application/pdf', 'savedPath' => $old]);

        $input = $this->protocolForm(['protocolnum' => $p->protocolnum, 'etos' => $p->etos, 'fakelos' => 'Φ.1']);
        $this->writer_()->update($admin, $p->fresh(), $input, [['file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nNEW")]]);

        $this->assertSame([$row->id], $p->attachments()->pluck('id')->all());
        $this->assertSame("%PDF-1.4\nNEW", Storage::get($old));
        $this->assertSame([$old], Storage::allFiles('arxeio/Φ.1'));
    }

}
