<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Attachment;
use App\Models\Protocol;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** R1b: the rebuilt protocol form (App\Livewire\ProtocolForm). Saving rules themselves: ProtocolWriterTest. */
class ProtocolFormTest extends FeatureTestCase
{
    public function test_number_shows_at_once_whether_it_is_free_or_used(): void
    {
        $this->setting('protocolValidate', 0);
        $used = Protocol::factory()->number(7)->create();
        Protocol::factory()->number(8)->placeholder()->create();

        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->assertDontSee('Κενό: ο επόμενος ελεύθερος')->assertDontSee('Ελεύθερος');   // R1g: untouched = nothing to say
        $this->assertMatchesRegularExpression('/protocol-number\s+is-valid/', $form->html());   // … but the green border
        $form
            ->set('form.protocolnum', '9')->assertSee('✔ Ελεύθερος')
            ->set('form.protocolnum', '7')->assertSee('✖ Δεσμευμένος από το')->assertSee('/home/' . $used->id, false)
            ->set('form.protocolnum', '8')->assertSee('Κρατημένος ως «ΕΛΕΥΘΕΡΟ»')
            ->set('form.protocolnum', 'x1')->assertSee('Γράψτε θετικό ακέραιο αριθμό.')
            ->set('form.etos', (string) (now()->year - 1))->set('form.protocolnum', '7')->assertSee('✔ Ελεύθερος')
            ->set('form.protocolnum', '')->assertSee('Κενό: ο επόμενος ελεύθερος');
    }

    /**
     * R5zn (owner, 2026-12-17): a free number above the next one (a copy-paste, a key pressed twice) is still «Ελεύθερος»
     * but warned in amber, with the numbers left empty and where the automatic numbering would go on; it can be saved.
     * A gap below the next number is filled without a word; over 999.999 is red while typing, as the save says it.
     */
    public function test_a_number_above_the_next_one_is_warned(): void
    {
        $this->setting('protocolValidate', 0);
        Protocol::factory()->number(12499)->create();
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class);

        $form->set('form.protocolnum', '12500')->assertSee('✔ Ελεύθερος')->assertDontSeeHtml('id="number-ahead"');
        $this->assertMatchesRegularExpression('/protocol-number\s+is-valid/', $form->html());

        $form->set('form.protocolnum', '12501')->assertSee('✔ Ελεύθερος')->assertSeeHtml('id="number-ahead"')
            ->assertSee('Μεγαλύτερος από τον επόμενο (12500):')->assertSee('θα μείνει κενός ο 12500')
            ->assertSee('θα συνεχίσει από το 12502');
        foreach (['125000' => ['12500–124999', '112500 αριθμοί', 125001], '22500' => ['12500–22499', '10000 αριθμοί', 22501]] as $typed => [$range, $count, $after]) {
            $form->set('form.protocolnum', (string) $typed)->assertSee('✔ Ελεύθερος')
                ->assertSee("θα μείνουν κενοί οι $range ($count)")->assertSee("θα συνεχίσει από το $after");
            $this->assertMatchesRegularExpression('/protocol-number\s+border-warning/', $form->html());
            $this->assertDoesNotMatchRegularExpression('/protocol-number\s+is-(valid|invalid)/', $form->html());
        }

        $form->set('form.protocolnum', '126435500')->assertSee('Ο Αρ. Πρωτοκόλλου είναι έως 999.999.')
            ->assertDontSee('Ελεύθερος')->assertDontSeeHtml('id="number-ahead"');
        $this->assertMatchesRegularExpression('/protocol-number\s+is-invalid/', $form->html());

        $form->set('form.protocolnum', '1250')->assertSee('✔ Ελεύθερος')->assertDontSeeHtml('id="number-ahead"');   // a gap

        // a warning only: saved with the number typed
        $form->set('form.protocolnum', '125000')->set('form.thema', 'Με λάθος αριθμό')->set('form.fakelos', 'Φ.1')
            ->call('save')->assertHasNoErrors();
        $this->assertTrue(Protocol::where('protocolnum', 125000)->where('thema', 'Με λάθος αριθμό')->exists());
    }

    /** R5zn: the same when the number of a saved protocol changes; its own number, even the highest, says nothing */
    public function test_a_saved_protocols_number_changed_above_the_next_one_is_warned(): void
    {
        $this->setting('protocolValidate', 0);
        $lower = Protocol::factory()->number(20)->create();
        $highest = Protocol::factory()->number(21)->create();

        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $highest])
            ->assertDontSeeHtml('id="number-ahead"')->assertDontSee('Ελεύθερος');
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $lower])
            ->set('form.protocolnum', '22')->assertSee('✔ Ελεύθερος')->assertDontSeeHtml('id="number-ahead"')
            ->set('form.protocolnum', '30')->assertSeeHtml('id="number-ahead"')
            ->assertSee('Μεγαλύτερος από τον επόμενο (22):')->assertSee('θα μείνουν κενοί οι 22–29 (8 αριθμοί)')
            ->set('form.etos', (string) (now()->year - 1))->set('form.protocolnum', '3')   // a year without protocols: next is 1
            ->assertSee('Μεγαλύτερος από τον επόμενο (1):')->assertSee('θα μείνουν κενοί οι 1–2 (2 αριθμοί)');
    }

    /** R5zn: without numbering per year the next number goes on from the latest year's highest */
    public function test_without_numbering_per_year_the_next_number_is_the_books(): void
    {
        $this->setting('protocolValidate', 0);
        $this->setting('yearInUse', 0);
        Protocol::factory()->number(50)->create();
        Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->set('form.protocolnum', '51')->assertDontSeeHtml('id="number-ahead"')
            ->set('form.protocolnum', '510')->assertSee('Μεγαλύτερος από τον επόμενο (51):');
    }

    /**
     * R5zn, Codex review of #424: without numbering per year next() reads only the latest year, so a number in an older
     * year never moves it: an older year's protocol, as it is or with another number, says nothing about a jump.
     */
    public function test_without_numbering_per_year_an_older_years_number_is_not_warned(): void
    {
        $this->setting('protocolValidate', 0);
        $this->setting('yearInUse', 0);
        $year = (int) now()->year;
        $older = Protocol::factory()->number(100, $year - 1)->create();
        Protocol::factory()->number(20, $year)->create();

        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $older])
            ->assertDontSeeHtml('id="number-ahead"')
            ->set('form.protocolnum', '150')->assertSee('✔ Ελεύθερος')->assertDontSeeHtml('id="number-ahead"')
            ->set('form.etos', (string) $year)->assertSee('Μεγαλύτερος από τον επόμενο (21):');   // moved into the latest year
        Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->set('form.protocolnum', '30')->assertSee('Μεγαλύτερος από τον επόμενο (21):');
    }

    /**
     * R5zn (owner, 2026-12-17): «Αποθήκευση» checks the number once more: taken by another user since the form showed
     * it «Ελεύθερος» (a new protocol, or a saved one's number changed), nothing is saved, the form keeps what was typed
     * and the field says who has it now.
     */
    public function test_a_number_taken_by_another_user_meanwhile_is_refused_on_save(): void
    {
        $this->setting('protocolValidate', 0);
        Protocol::factory()->number(9)->create();
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->set('form.protocolnum', '10')->set('form.thema', 'Δικό μου')->set('form.fakelos', 'Φ.1')->assertSee('✔ Ελεύθερος');
        $other = Protocol::factory()->number(10)->create(['user_id' => $this->writer()->id, 'thema' => 'Του άλλου']);
        $form->call('save')->assertHasErrors('protocolnum')->assertNoRedirect()
            ->assertSee('Ο Αρ. Πρωτοκόλλου 10 υπάρχει ήδη για το έτος')
            ->assertSee('✖ Δεσμευμένος από το')->assertSeeHtml('/home/'.$other->id)
            ->assertSet('form.thema', 'Δικό μου')->assertSet('form.protocolnum', '10');
        $this->assertFalse(Protocol::where('thema', 'Δικό μου')->exists());

        $saved = Protocol::factory()->number(5)->create(['thema' => 'Αποθηκευμένο']);
        $edit = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $saved])
            ->set('form.protocolnum', '11')->assertSee('✔ Ελεύθερος');
        $third = Protocol::factory()->number(11)->create(['user_id' => $this->writer()->id]);
        $edit->call('save')->assertHasErrors('protocolnum')
            ->assertSee('Ο Αρ. Πρωτοκόλλου 11 υπάρχει ήδη για το έτος')->assertSeeHtml('/home/'.$third->id)
            ->assertSet('form.protocolnum', '11');
        $this->assertSame(5, $saved->fresh()->protocolnum);
    }

    /**
     * R5zo (owner, 2026-12-17): in January, with «Ενεργό έτος πρωτοκόλλησης» still last year, the new protocol's form says
     * so as it opens, to every user who registers: red when Αποθήκευση will be refused (checks on), amber when it would
     * be saved in last year (checks off); the administrator gets the link to the setting, the others «Ενημερώστε τον
     * διαχειριστή». Nothing with the new year written, with the setting empty, or on a saved protocol.
     */
    public function test_a_banner_when_the_year_in_use_is_still_last_year(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-04 08:30'));
        $saved = Protocol::factory()->number(5, 2026)->create();
        $this->setting('yearInUse', 2026);
        $this->setting('protocolValidate', 1);

        $writer = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->assertSee('Το «Ενεργό έτος πρωτοκόλλησης» είναι 2026, ενώ σήμερα είναι 2027.')
            ->assertSee('Νέο πρωτόκολλο δεν καταχωρίζεται μέχρι να αλλάξει.')->assertSee('Ενημερώστε τον διαχειριστή.')
            ->assertDontSeeHtml('/settings?setting=yearInUse');
        $this->assertMatchesRegularExpression('/alert alert-danger[^"]*" role="alert" id="year-behind"/', $writer->html());
        // as said: the save is refused
        $writer->set('form.thema', 'Πρώτο του 2027')->set('form.fakelos', 'Φ.1')->call('save')->assertHasErrors('etos');

        Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->assertSeeHtml('/settings?setting=yearInUse')->assertSee('2027 (η αρίθμηση ξεκινά από το 1) ή κενό (ο αριθμός συνεχίζει).')
            ->assertDontSee('Ενημερώστε τον διαχειριστή.');

        $this->setting('protocolValidate', 0);
        $amber = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->assertSee('Το νέο πρωτόκολλο θα καταχωριστεί στο 2026, με τον επόμενο αριθμό του 2026.');
        $this->assertMatchesRegularExpression('/alert alert-warning[^"]*" role="alert" id="year-behind"/', $amber->html());

        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $saved])->assertDontSeeHtml('id="year-behind"');
        foreach ([2027, ''] as $value) {
            $this->setting('yearInUse', $value);
            Livewire::actingAs($this->writer())->test(ProtocolForm::class)->assertDontSeeHtml('id="year-behind"');
        }
    }

    /** R1g: an existing protocol's own number says nothing until it is changed; a number from a missing-number row does. */
    /** R1o (owner, 2026-11-26): the time left to change the protocol in days, hours and minutes, not «5936 λεπτά». */
    public function test_the_time_left_to_change_it_is_readable(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 6000);
        $writer = $this->writer();
        $p = Protocol::factory()->number(3)->create(['user_id' => $writer->id]);
        $p->timestamps = false;
        $p->updated_at = now()->subMinutes(64);
        $p->save();
        $this->actingAs($writer)->get("/home/{$p->id}")->assertOk()
            ->assertSee('Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη 4 μέρες, 2 ώρες, 56 λεπτά.')->assertDontSee('5936 λεπτά');
    }

    /**
     * R1p (owner, 2026-11-26): keywords offered in the form as in the inbox (R5d/R5e), from the subject once it is left
     * and from the files' names as soon as they are added; a chosen one is no longer offered; readers get none.
     */
    public function test_keywords_are_offered_from_the_subject_and_the_files(): void
    {
        Protocol::factory()->create(['keywords' => 'ημερίδα, Επιμόρφωση', 'thema' => 'Ιατρική γνωμάτευση μαθητή']);
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->assertDontSeeHtml('id="keyword-suggestions"');   // nothing typed, no files: nothing offered

        $form->set('form.thema', 'Πρόσκληση σε επιμορφωτική ημερίδα')
            ->assertSeeHtml('data-suggest="ημερίδα"')->assertSeeHtml('data-suggest="επιμορφωτική"')
            ->assertDontSeeHtml('data-suggest="ΓΝΩΜΑΤΕΥΣΗ"');
        // a file added: its name counts too (in capitals, it takes the spelling of earlier subjects)
        $form->set('uploads', [UploadedFile::fake()->createWithContent('ΙΑΤΡΙΚΗ ΓΝΩΜΑΤΕΥΣΗ.pdf', '%PDF-1.4 x')])
            ->assertSeeHtml('data-suggest="γνωμάτευση"');
        // chosen: in the field, no longer offered
        $form->call('addTag', 'keywords', 'ημερίδα')
            ->assertSet('form.keywords', 'ημερίδα')->assertDontSeeHtml('data-suggest="ημερίδα"');

        $saved = Protocol::factory()->create(['thema' => 'Εκπαιδευτική εκδρομή']);
        $this->actingAs($this->reader())->get('/home/'.$saved->id)->assertOk()->assertDontSee('id="keyword-suggestions"', false);
        $this->actingAs($this->admin())->get('/home/'.$saved->id)->assertOk()->assertSee('data-suggest="εκπαιδευτική"', false);
    }

    public function test_free_status_only_after_the_number_is_changed(): void
    {
        $this->setting('protocolValidate', 0);
        $p = Protocol::factory()->number(20)->create();
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])->assertDontSee('Ελεύθερος');
        $this->assertMatchesRegularExpression('/protocol-number\s+is-valid/', $form->html());
        $form->set('form.protocolnum', '21')->assertSee('✔ Ελεύθερος');
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['prefillNum' => 19])->assertSee('✔ Ελεύθερος');
    }

    /** R1g (owner, 2026-11-18): the number in the middle; "Διεκπεραιώθηκε την" high; assignment and receipt lower. */
    public function test_layout_number_in_the_middle_rarely_used_sections_lower(): void
    {
        $p = Protocol::factory()->number(30)->create();
        $html = $this->actingAs($this->admin())->get('/home/' . $p->id)->assertOk()->getContent();
        $pos = fn (string $needle) => strpos($html, $needle);

        $this->assertTrue($pos('number-head-year') < $pos('number-head-number') && $pos('number-head-number') < $pos('number-head-date'));
        $this->assertTrue($pos('id="done-card"') < $pos('id="f-out_to"'), 'done date above the outgoing section');
        $this->assertTrue($pos('id="f-diekp_date"') < $pos('id="attachments"'));
        // R1i: the default arrangement keeps this; the row below the columns is the "bottom" place
        $this->assertTrue($pos('id="attachments"') < $pos('data-zone="bottom"'));
        $this->assertTrue($pos('data-zone="bottom"') < $pos('id="f-handle"'), 'assignment below the attachments');
        $this->assertTrue($pos('data-zone="bottom"') < $pos('id="receipt-title"'), 'receipt by e-mail below too');
    }

    /** R1i (owner, 2026-11-18): each user moves and collapses the sections, one or two columns; saved per user */
    public function test_each_user_arranges_the_sections(): void
    {
        [$me, $other] = [$this->writer(), $this->writer()];
        $order = fn ($user) => \App\Support\UserPreferences::formLayout($user->fresh());

        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => new Protocol()]);
        $form->call('moveSection', 'attachments', 0, 'left');
        $this->assertSame(['attachments', 'general', 'incoming'], $order($me)['zones']['left']);
        $this->assertSame(['done', 'outgoing'], $order($me)['zones']['right']);

        $form->call('moveSection', 'assign', 1, 'right')->call('moveSection', 'receipt', 99, 'right');
        $this->assertSame(['done', 'assign', 'outgoing', 'receipt'], $order($me)['zones']['right']);
        $this->assertSame([], $order($me)['zones']['bottom'], 'a place may be left empty');

        $form->call('toggleSection', 'incoming')->call('setColumns', 1)
            ->assertSee('one-column', false)
            ->assertSeeHtml('data-section-toggle="incoming"');
        $this->assertSame(['incoming'], $order($me)['collapsed']);
        $this->assertSame(1, $order($me)['columns']);
        // a collapsed section's fields are hidden, but still there (their values are kept)
        $html = $form->html();
        $this->assertMatchesRegularExpression('~id="f-in_num"~', $html);
        $this->assertMatchesRegularExpression('~data-section-toggle="incoming"[^>]*>\s*<i class="bi bi-chevron-down"~', $html);

        // unknown sections or places change nothing
        $form->call('moveSection', 'nonsense', 0, 'left')->call('moveSection', 'general', 0, 'roof');
        $this->assertSame(['attachments', 'general', 'incoming'], $order($me)['zones']['left']);

        // another user still has the default; the reset brings it back
        $this->assertSame(\App\Support\UserPreferences::FORM_DEFAULT, $order($other));
        $form->call('resetLayout');
        $this->assertSame(\App\Support\UserPreferences::FORM_DEFAULT, $order($me));
    }

    /**
     * R1za (owner, 2026-12-08): Μία στήλη / Δύο στήλες and Επαναφορά διάταξης are under ⚙ of the protocol page, no longer
     * a row above the sections; the menu shows which is on and is told after each change (it is not redrawn).
     */
    public function test_the_layout_choices_are_under_the_gear(): void
    {
        $me = $this->writer();
        $html = $this->actingAs($me)->get('/home')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="layout-tools"', $html, 'no row above the sections');
        $prefs = substr($html, strpos($html, 'class="dropdown page-prefs"'));
        $prefs = substr($prefs, 0, strpos($prefs, 'id="form-sections"'));
        $this->assertMatchesRegularExpression('~data-pref-tip="form" title="Πώς είναι τοποθετημένες[^"]*".*?Διάταξη ενοτήτων.*?class="form-columns-choice".*?id="layout-one" wire:click="setColumns\(1\)"\s+data-form-columns="1" aria-pressed="false".*?Μία στήλη'
            .'.*?id="layout-two" wire:click="setColumns\(2\)"\s+data-form-columns="2" aria-pressed="true".*?Δύο στήλες.*?</div>\s*<button[^>]*id="layout-reset" wire:click="resetLayout".*?Επαναφορά διάταξης~s', $prefs);

        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => new Protocol()]);
        $form->call('setColumns', 7)->assertDispatched('form-columns', columns: 2);   // not a choice: the default
        $form->call('setColumns', 1)->assertDispatched('form-columns', columns: 1);
        $this->assertMatchesRegularExpression('~data-form-columns="1" aria-pressed="true"~', $this->actingAs($me->fresh())->get('/home')->getContent());
        $form->call('resetLayout')->assertDispatched('form-columns', columns: 2);
    }

    /** R1i: a collapsed section opens by itself when one of its fields has an error */
    /** R1l (owner, 2026-11-25): a refused save keeps its errors at their fields and tells the browser to show the first */
    public function test_a_refused_save_tells_the_page_to_show_the_error(): void
    {
        // editing a protocol with files: its folder cannot be emptied (the files' place depends on it)
        $p = Protocol::factory()->number(41)->create(['fakelos' => 'Φ.1', 'thema' => 'Με αρχείο']);
        Attachment::factory()->withFile()->create(['protocol_id' => $p->id, 'name' => 'έγγραφο.pdf']);
        $page = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.fakelos', '')->call('save');
        $page->assertHasErrors('fakelos')->assertDispatched('form-refused')->assertNoRedirect();
        $this->assertMatchesRegularExpression('~id="f-fakelos" class="form-control folder-input\s+is-invalid~', $page->html());
        $this->assertSame('Φ.1', $p->fresh()->fakelos);

        // saved: no such event
        $page->set('form.fakelos', 'Φ.1')->set('form.thema', 'Με αρχείο, αλλαγμένο')->call('save')->assertHasNoErrors()->assertNotDispatched('form-refused');
        $this->assertSame('Με αρχείο, αλλαγμένο', $p->fresh()->thema);
    }

    /** R1zd (owner, 2026-12-22): the page read the same protocol two or three times (the dev machine's N+1 warning) */
    public function test_the_page_of_a_saved_protocol_reads_its_files_and_assignments_once(): void
    {
        $this->setting('protocolValidate', 0);   // an administrator may change the number, so it is checked while the page is drawn
        $p = Protocol::factory()->number(42)->create(['fakelos' => 'Φ.1']);
        Attachment::factory()->count(2)->withFile()->create(['protocol_id' => $p->id]);
        $seen = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$seen) {
            if (preg_match('~^select \* from `(attachments|protocol_assignments)` where `[^`]+`\.`protocol_id` in~', $q->sql, $m)) {
                $seen[] = $m[1];
            }
        });
        $this->actingAs($this->admin())->get('/home/'.$p->id)->assertOk();

        $this->assertEqualsCanonicalizing(['attachments', 'protocol_assignments'], $seen);
    }

    /** R1m (owner, 2026-11-25): an attachment that is only an ΑΔΑ: the pill says ΑΔΑ, the code is the link on the left */
    public function test_an_ada_only_attachment_shows_its_code_on_the_left(): void
    {
        $this->setting('diavgeiaUrl', 'https://diavgeia.gov.gr/doc/');
        $p = Protocol::factory()->number(42)->create(['fakelos' => 'Φ.1']);
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => null, 'savedPath' => null, 'ada' => '9ΒΥΞ46ΝΚΠΔ-ΤΤΤ']);
        Attachment::factory()->withFile()->create(['protocol_id' => $p->id, 'name' => 'απόφαση.pdf', 'ada' => 'ΩΡΖ46ΝΚΠΔ-ΑΑΑ']);
        $html = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])->html();
        preg_match_all('~<div class="file-row border-bottom py-1 attachment-row".*?(?=<div class="file-row border-bottom py-1 attachment-row"|</section>)~s', $html, $rows);
        $ada = collect($rows[0])->first(fn ($r) => str_contains($r, '9ΒΥΞ46ΝΚΠΔ-ΤΤΤ'));
        $file = collect($rows[0])->first(fn ($r) => str_contains($r, 'απόφαση.pdf'));

        $this->assertMatchesRegularExpression('~<span class="badge text-bg-info">ΑΔΑ</span>.*?<a href="'.preg_quote('https://diavgeia.gov.gr/doc/'.rawurlencode('9ΒΥΞ46ΝΚΠΔ-ΤΤΤ'), '~').'" target="_blank" class="text-break me-auto attachment-ada"[^>]*>9ΒΥΞ46ΝΚΠΔ-ΤΤΤ</a>~s', $ada);
        $this->assertStringNotContainsString('Μόνο ΑΔΑ', $ada);
        $this->assertStringNotContainsString('ΑΡΧΕΙΟ', $ada);
        $this->assertStringNotContainsString('ΑΔΑ 9ΒΥΞ46ΝΚΠΔ-ΤΤΤ', $ada, 'not twice (the badge on the right is gone)');
        // a file with an ΑΔΑ: as before (its type, its name, the ΑΔΑ badge on the right)
        $this->assertStringContainsString('>PDF</span>', $file);
        $this->assertStringContainsString('ΑΔΑ ΩΡΖ46ΝΚΠΔ-ΑΑΑ</a>', $file);
        $this->assertStringNotContainsString('attachment-ada', $file);
    }

    public function test_a_collapsed_section_with_an_error_opens(): void
    {
        $this->setting('protocolValidate', 1);
        $me = $this->writer();
        \App\Support\UserPreferences::setFormLayout($me, ['collapsed' => ['incoming']] + \App\Support\UserPreferences::FORM_DEFAULT);

        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => new Protocol()]);
        $this->assertMatchesRegularExpression('~data-section-toggle="incoming"[^>]*>\s*<i class="bi bi-chevron-down"~', $form->html());
        $form->set('form.thema', 'Με εισερχόμενο')->set('form.in_num', '12')->call('save');
        $this->assertNotEmpty($form->errors()->get('in_date'), 'incoming without date is refused while checks are on');
        $this->assertMatchesRegularExpression('~data-section-toggle="incoming"[^>]*>\s*<i class="bi bi-chevron-up"~', $form->html());
    }

    /** review of R1i: a file refused when dropped on a collapsed Συνημμένα opens it, so the reason is seen */
    public function test_a_refused_drop_opens_a_collapsed_attachments_section(): void
    {
        $me = $this->writer();
        \App\Support\UserPreferences::setFormLayout($me, ['collapsed' => ['attachments']] + \App\Support\UserPreferences::FORM_DEFAULT);

        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => new Protocol()]);
        $this->assertMatchesRegularExpression('~data-section-toggle="attachments"[^>]*>\s*<i class="bi bi-chevron-down"~', $form->html());
        $form->set('picked', [UploadedFile::fake()->createWithContent('κακό.vbs', 'x')])->assertHasErrors('picked');
        $this->assertMatchesRegularExpression('~data-section-toggle="attachments"[^>]*>\s*<i class="bi bi-chevron-up"~', $form->html());
    }

    public function test_users_who_can_not_choose_see_the_number_given_on_save(): void
    {
        Protocol::factory()->number(41)->create();
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->assertSee('Δίνεται κατά την αποθήκευση (επόμενος: 42)')->assertDontSee('id="number-status"', false);
    }

    public function test_save_creates_the_protocol_and_opens_it(): void
    {
        $writer = $this->writer();
        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->set('form.thema', 'Πρόσκληση -- σε ημερίδα')->set('form.fakelos', 'Φ.1')
            ->call('save')->assertHasNoErrors()->assertRedirect(url('/home/' . Protocol::firstOrFail()->id));

        $p = Protocol::firstOrFail();
        $this->assertSame(['Πρόσκληση -- σε ημερίδα', 'Φ.1', $writer->id], [$p->thema, $p->fakelos, $p->user_id]);
        $this->assertStringContainsString("Καταχωρίστηκε με αριθμό {$p->protocolnum}/{$p->etos}", session('notification')['message']);
    }

    public function test_errors_show_next_to_the_fields_and_keep_what_was_typed(): void
    {
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Εισερχόμενο')->set('form.in_num', '12/3')
            ->set('form.in_paraliptis', '')   // R7b: a new protocol starts with the user as receiver; emptied here
            ->call('save')
            ->assertHasErrors(['in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis'])
            ->assertSee('Συμπληρώστε τον τόπο έκδοσης.')
            ->assertSet('form.thema', 'Εισερχόμενο')->assertSet('form.in_num', '12/3');
        $this->assertSame(0, Protocol::count());
    }

    /** R1e/R1f: related numbers are tags; existing protocol = green ✔ with a link ↗ (new tab), others orange ⚠. */
    public function test_related_numbers_are_checked_tags_linking_to_existing_protocols(): void
    {
        $year = (int) now()->year;
        $mine = Protocol::factory()->number(12)->create(['thema' => 'Σχετικό δώδεκα']);
        $old = Protocol::factory()->number(40)->create(['etos' => $year - 1]);
        $writer = $this->writer();

        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->call('addTag', 'sxetiko', '12')                                  // a bare number gets the year
            ->call('addTag', 'sxetiko', '40/' . ($year - 1) . '; 77, φ.3')      // pasted list
            ->call('addTag', 'sxetiko', '12/' . $year)                         // no repeats
            ->assertSet('form.sxetiko', "12/$year, 40/" . ($year - 1) . ', 77/' . $year . ', φ.3');
        $html = $form->html();
        $form->assertSeeHtml('href="' . url('/home/' . $mine->id) . '" target="_blank"')
            ->assertSeeHtml('title="Σχετικό δώδεκα"')
            ->assertSeeHtml('href="' . url('/home/' . $old->id) . '" target="_blank"')
            ->assertSeeHtml('aria-label="Αφαίρεση 77/' . $year . '"')
            ->assertSeeHtml('aria-label="Αφαίρεση φ.3"')
            ->assertSeeHtml('title="Δεν υπάρχει πρωτόκολλο 77/' . $year . '"')
            ->assertSeeHtml('title="Δεν είναι αριθμός πρωτοκόλλου (π.χ. 12/2026)"');
        $this->assertSame(2, substr_count($html, 'tag-ok'));
        $this->assertSame(2, substr_count($html, 'tag-missing'));
        $this->assertSame(2, substr_count($html, 'icon-check'));
        $this->assertSame(2, substr_count($html, 'icon-warning'));

        // edited in place: the tag keeps its position; a bare number gets the year; editing to nothing removes it
        $form->call('editTag', 'sxetiko', 2, '13')->assertSet('form.sxetiko', "12/$year, 40/" . ($year - 1) . ", 13/$year, φ.3")
            ->call('editTag', 'sxetiko', 3, '')->assertSet('form.sxetiko', "12/$year, 40/" . ($year - 1) . ", 13/$year")
            ->call('editTag', 'sxetiko', 2, '12')->assertSet('form.sxetiko', "12/$year, 40/" . ($year - 1))   // already there
            ->call('addTag', 'sxetiko', '77, φ.3');

        $form->call('removeTag', 'sxetiko', 1)->assertSet('form.sxetiko', "12/$year, 77/$year, φ.3")
            ->set('form.thema', 'Με σχετικά')->set('form.fakelos', 'Φ.1')
            ->call('save')->assertHasNoErrors();
        $this->assertSame("12/$year, 77/$year, φ.3", Protocol::latest('id')->first()->sxetiko);

        // a writer limited to own/assigned protocols: green (it exists) but no link and no subject
        $this->setting('limitProtocolAccessList', 1);
        $limited = Livewire::actingAs($writer)->test(ProtocolForm::class)->call('addTag', 'sxetiko', '12');
        $limited->assertDontSeeHtml('href="' . url('/home/' . $mine->id) . '"')->assertDontSee('Σχετικό δώδεκα')
            ->assertSeeHtml('title="Υπάρχει πρωτόκολλο με αυτόν τον αριθμό"');
        $this->assertStringContainsString('tag-ok', $limited->html());
    }

    /** R1f: keywords as tags: no repeats (case and accents ignored), edited in place, saved as "a, b". */
    public function test_keywords_are_tags(): void
    {
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->call('addTag', 'keywords', 'Διαύγεια')
            ->call('addTag', 'keywords', 'εκδρομή;  σχολικά   έξοδα , διαυγεια')
            ->assertSet('form.keywords', 'Διαύγεια, εκδρομή, σχολικά έξοδα')
            ->assertSeeHtml('data-tag="σχολικά έξοδα"')
            ->call('editTag', 'keywords', 1, 'Εκδρομές')
            ->assertSet('form.keywords', 'Διαύγεια, Εκδρομές, σχολικά έξοδα')
            ->call('removeTag', 'keywords', 0)
            ->assertSet('form.keywords', 'Εκδρομές, σχολικά έξοδα')
            ->set('form.thema', 'Με λέξεις')->set('form.fakelos', 'Φ.1')
            ->call('save')->assertHasNoErrors();
        $this->assertSame('Εκδρομές, σχολικά έξοδα', Protocol::latest('id')->first()->keywords);

        // only these two fields
        Livewire::actingAs($this->admin())->test(ProtocolForm::class)->call('addTag', 'thema', 'x')->assertStatus(400);
    }

    public function test_fold_ignores_case_and_accents(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/fixtures/fold-cases.json')), true) as [$in, $out]) {
            $this->assertSame($out, \App\Support\TagList::fold($in), $in);
        }
    }

    public function test_same_subject_is_a_notice_not_a_question(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $writer = $this->writer();
        $mine = Protocol::factory()->number(1)->create(['thema' => 'Ίδιο θέμα', 'user_id' => $writer->id]);
        $hidden = Protocol::factory()->number(2)->create(['thema' => 'Ίδιο θέμα']);

        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->set('form.thema', 'Ίδιο θέμα')->set('form.fakelos', 'Φ.1')
            ->assertSee('Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα')
            ->assertSee('/home/' . $mine->id, false)
            ->assertDontSee('/home/' . $hidden->id . '"', false)   // only protocols the user may see
            ->call('save')->assertHasNoErrors();                   // never blocks
        $this->assertSame(3, Protocol::count());
    }

    public function test_reader_sees_a_read_only_form(): void
    {
        $p = Protocol::factory()->number(1)->create(['thema' => 'Για ανάγνωση']);

        Livewire::actingAs($this->reader())->test(ProtocolForm::class, ['protocol' => $p])
            ->assertSee('Για ανάγνωση')->assertDontSee('>Αποθήκευση<', false)
            ->assertSeeHtml('<fieldset class="card shadow-sm mb-3" disabled>')
            ->set('form.thema', 'Αλλοιωμένο')->call('save')->assertDispatched('toast', type: 'error');
        $this->assertSame('Για ανάγνωση', $p->fresh()->thema);
    }

    /**
     * R1j (owner, 2026-11-20): one floating Αποθήκευση; no Νέο / Λίστα (the top bar has them). R1q (owner, 2026-11-27): ◀ ▶
     * in the title line; copy, receipt and delete stacked at the right, with icons; no «Σύνδεσμος».
     */
    public function test_the_actions_one_floating_save_and_copy_receipt_at_the_end(): void
    {
        $this->setting('protocolValidate', 0);   // administrators choose the number, so they may delete (Διαγραφή shown)
        $p = Protocol::factory()->number(7)->create();
        $html = $this->actingAs($this->admin())->get('/home/'.$p->id)->assertOk()->getContent();
        $form = substr($html, (int) strpos($html, 'id="protocol-form"'));
        $form = substr($form, 0, strpos($form, '</form>'));

        $this->assertSame(1, substr_count($form, 'type="submit"'), 'one save button');
        $this->assertMatchesRegularExpression('~<div class="form-save-float">\s*<button type="submit"[^>]*id="form-save"~', $form);
        $this->assertStringNotContainsString('href="'.url('/home/list').'"', $form, 'no Λίστα in the form');
        $this->assertStringNotContainsString('href="'.url('/home').'"', $form, 'no Νέο in the form');

        // R1q (owner, 2026-11-27): ◀ ▶ in the title line; Αντιγραφή ως νέο, Απόδειξη, Διαγραφή stacked at the right of the
        // number, in that order and first in the page's order (TAB goes Έτος → number → date → fields); no «Σύνδεσμος»
        $head = substr($form, strpos($form, 'form-head'), strpos($form, 'card-body') - strpos($form, 'form-head'));
        $this->assertMatchesRegularExpression('~form-head-title.*form-head-nav.*data-action="previous".*Προηγούμενο.*data-action="next".*Επόμενο~s', $head);
        $stack = substr($form, strpos($form, 'data-form-actions'), strpos($form, 'number-head-year') - strpos($form, 'data-form-actions'));
        $order = array_map(fn ($needle) => strpos($stack, $needle), ['data-action="copy"', 'data-action="receipt"', 'data-action="delete"']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order, 'copy, receipt, delete, top to bottom');
        $this->assertMatchesRegularExpression('~data-action="copy"[^>]*>\s*<i class="bi bi-copy~', $stack);
        $this->assertMatchesRegularExpression('~data-action="receipt"[^>]*>\s*<i class="bi bi-receipt~', $stack);
        $this->assertLessThan(strpos($form, 'id="f-etos"'), strpos($form, 'data-form-actions'), 'before the year in the page');
        $this->assertStringNotContainsString('data-copy-link', $form);
        $this->assertStringNotContainsString('Σύνδεσμος', $form);
        $this->assertDoesNotMatchRegularExpression('~id="f-etos"[^>]*tabindex="-1"~', $form, 'the year is in the TAB order');
        $this->assertGreaterThan(3, substr_count($form, 'p-0 section-toggle"'));
        $this->assertSame(substr_count($form, 'p-0 section-toggle"'), substr_count($form, 'p-0 section-toggle" tabindex="-1"'), 'the sections\' ▴ are not');

        $new = $this->actingAs($this->writer())->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('id="form-save"', $new, 'a new protocol is saved by the same button');
        $this->assertStringNotContainsString('data-action="copy"', $new);
        $this->assertStringNotContainsString('data-form-actions', $new);
        $this->assertStringNotContainsString('data-action="previous"', $new);

        // readers only view: no copy as new, no delete; Z34: no receipt either (its route is for writers: it sent them
        // to the list)
        $read = $this->actingAs($this->reader())->get('/home/'.$p->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-action="copy"', $read);
        $this->assertStringNotContainsString('data-action="delete"', $read);
        $this->assertStringNotContainsString('data-action="receipt"', $read);
        $this->get('/receipt/'.$p->id)->assertRedirect('home/list');
        $this->assertStringNotContainsString('id="form-save"', $read);
        $this->assertFalse($this->reader()->can('create', Protocol::class));
        $this->assertTrue($this->writer()->can('create', Protocol::class));
    }

    /** R1k (owner, 2026-11-20): "Αποθήκευση" in the leave dialog saves, then goes where the user was going (only here). */
    public function test_save_then_go_on_only_within_the_application(): void
    {
        $p = Protocol::factory()->number(7)->create(['thema' => 'Πριν']);
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.thema', 'Μετά')->call('save', '/home/list?page=2')->assertRedirect('/home/list?page=2');
        $this->assertSame('Μετά', $p->fresh()->thema);

        foreach (['https://elsewhere.example/x', '//elsewhere.example/x', '/\\elsewhere.example', 'javascript:alert(1)', '/a b', ''] as $bad) {
            $this->assertNull(ProtocolForm::sameSite($bad), $bad);
            // the page opened now (fresh): Z33 (C31) refuses once a form opened before another save changed Θέμα
            Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p->fresh()])
                ->set('form.thema', 'Ξανά')->call('save', $bad)->assertRedirect(url('/home/'.$p->id));
        }
        $this->assertSame('/home/3', ProtocolForm::sameSite('/home/3'));

        // the page knows the labels and the users for the list of changes, and has the dialog
        $html = $this->actingAs($this->admin())->get('/home/'.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('x-data="unsavedChanges({ labels:', $html);
        $this->assertStringContainsString('id="unsaved-dialog"', $html);
        $this->assertStringContainsString('class="unsaved-dot', $html);
    }

    public function test_reader_assigned_for_handling_marks_it_done(): void
    {
        $reader = $this->reader();
        $p = Protocol::factory()->number(1)->assignedTo($reader)->create(['fakelos' => 'Φ.1']);

        Livewire::actingAs($reader)->test(ProtocolForm::class, ['protocol' => $p])
            ->assertSee('Διεκπεραιώθηκε')->call('markDone')->assertRedirect();

        $p->refresh();
        $this->assertSame(now()->toDateString(), $p->diekp_date->toDateString());
        $this->assertStringContainsString("διεκπεραιώθηκε από {$reader->name}", $p->paratiriseis);
    }

    public function test_copy_keeps_the_content_but_not_the_number(): void
    {
        $handler = $this->writer();
        $p = Protocol::factory()->number(3)->incoming()->assignedTo($handler)->create(['thema' => 'Προς αντιγραφή', 'fakelos' => 'Φ.1']);

        Livewire::actingAs($this->assigner())->test(ProtocolForm::class, ['protocol' => $p, 'copy' => true])
            ->assertSee('Αντιγραφή ως νέο πρωτόκολλο')
            ->assertSet('form.thema', 'Προς αντιγραφή')->assertSet('form.in_num', $p->in_num)->assertSet('handle', [(string) $handler->id])
            ->call('save')->assertHasNoErrors();

        $this->assertSame(2, Protocol::where('thema', 'Προς αντιγραφή')->count());
        $this->assertSame(4, Protocol::max('protocolnum'));
    }

    /** R1zb (owner, 2026-12-09): a copy offers the original's number for «Σχετικοί αριθμοί»; nothing is added unasked */
    public function test_a_copy_suggests_the_original_number_as_related(): void
    {
        $p = Protocol::factory()->number(3)->create(['thema' => 'Αρχικό', 'fakelos' => 'Φ.1', 'sxetiko' => '1/2020']);
        $number = "3/{$p->etos}";

        Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p, 'copy' => true])
            ->assertSet('form.sxetiko', '1/2020')->assertSet('copyOfNumber', $number)
            ->assertSeeHtml('id="related-suggestions"')->assertSeeHtml('data-suggest="'.$number.'"')
            ->call('addTag', 'sxetiko', $number)
            ->assertSet('form.sxetiko', "1/2020, {$number}")->assertDontSeeHtml('id="related-suggestions"')
            ->call('removeTag', 'sxetiko', 1)->assertSeeHtml('id="related-suggestions"')
            ->call('addTag', 'sxetiko', '03')   // a bare number of the same year is the same protocol
            ->assertDontSeeHtml('id="related-suggestions"');

        // not when editing the protocol itself, nor on a new one
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])->assertDontSeeHtml('id="related-suggestions"');
        Livewire::actingAs($this->admin())->test(ProtocolForm::class)->assertSet('copyOfNumber', '')->assertDontSeeHtml('id="related-suggestions"');
    }

    public function test_files_are_uploaded_with_the_save(): void
    {
        $writer = $this->writer();
        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->set('form.thema', 'Με συνημμένο')->set('form.fakelos', 'Φ.1')
            ->set('uploads', [UploadedFile::fake()->createWithContent('Απόφαση.pdf', '%PDF-1.4 απόφαση')])
            ->set('newAda', 'ΨΩ1Δ46ΜΤΛΗ-ΑΒΓ')
            ->call('save')->assertHasNoErrors();

        $p = Protocol::firstOrFail();
        $file = $p->attachments()->whereNotNull('savedPath')->firstOrFail();
        $this->assertSame('Απόφαση.pdf', $file->name);
        $this->assertSame('%PDF-1.4 απόφαση', Storage::get($file->savedPath));
        $this->assertSame(['ΨΩ1Δ46ΜΤΛΗ-ΑΒΓ'], $p->attachments()->whereNull('savedPath')->pluck('ada')->all());
    }

    public function test_attachment_goes_to_the_trash_from_the_form(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $writer->id, 'thema' => '']);   // open to writers
        $a = Attachment::factory()->withFile()->create(['protocol_id' => $p->id]);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->assertSee($a->name)->call('removeAttachment', $a->id)->assertDontSee('/download/' . $a->id, false);

        $this->assertTrue(Attachment::withTrashed()->find($a->id)->trashed());
    }

    public function test_administrator_deletes_a_protocol(): void
    {
        $this->setting('protocolValidate', 0);
        $p = Protocol::factory()->number(1)->create();
        $a = Attachment::factory()->withFile()->create(['protocol_id' => $p->id]);
        $path = $a->savedPath;

        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])
            ->call('deleteProtocol')->assertRedirect(url('/home/list'));

        $this->assertNull(Protocol::find($p->id));
        // R4b: its files wait in the trash, labelled with the protocol (before: deleted at once)
        $trashed = Attachment::onlyTrashed()->findOrFail($a->id);
        $this->assertSame("{$p->protocolnum}/{$p->etos} · {$p->thema}", $trashed->protocol_label);
        Storage::assertMissing($path);
        Storage::assertExists($trashed->savedPath);
    }

    public function test_page_offers_values_while_typing(): void
    {
        $writer = $this->writer();
        Protocol::factory()->number(1)->create(['in_topos_ekdosis' => 'Αθήνα', 'keywords' => 'σχολείο, εκδρομή', 'user_id' => $writer->id]);

        $this->actingAs($writer)->get('/home')->assertOk()
            ->assertSee('<datalist id="suggest-in_topos_ekdosis">', false)->assertSee('<option value="Αθήνα">', false)
            ->assertDontSee('<datalist id="suggest-keywords">', false)
            ->assertSee('list="suggest-in_topos_ekdosis"', false);
    }

    /** R1f: every keyword used, most used first; spellings differing in case/accents are one; limited users: theirs only. */
    public function test_keyword_and_folder_suggestions(): void
    {
        $writer = $this->writer();
        Protocol::factory()->number(1)->create(['keywords' => 'Διαύγεια, εκδρομή', 'user_id' => $writer->id]);
        Protocol::factory()->number(2)->create(['keywords' => 'διαύγεια; σχολικά έξοδα', 'user_id' => $writer->id]);
        Protocol::factory()->number(3)->create(['keywords' => 'Διαύγεια', 'user_id' => $writer->id]);
        Protocol::factory()->number(4)->create(['keywords' => 'απόρρητο θέμα']);   // someone else's

        $all = \App\Support\Suggestions::keywords($writer);
        $this->assertSame(['Διαύγεια', 3], $all[0]);
        $this->assertContains(['απόρρητο θέμα', 1], $all);
        $this->assertCount(4, $all);

        $this->setting('limitProtocolAccessList', 1);
        $mine = \App\Support\Suggestions::keywords($writer);
        $this->assertNotContains(['απόρρητο θέμα', 1], $mine);

        \App\Models\Keepvalue::create(['fakelos' => 'Φ.950', 'describe' => 'Εκδρομές </script> και μετακινήσεις']);
        $page = $this->actingAs($writer)->get('/home')->assertOk();
        $page->assertSee('<script type="application/json" id="suggest-keywords">[["Διαύγεια",3]', false)
            ->assertSee('id="suggest-folders"', false)
            ->assertSee('["Φ.950","Εκδρομές \\u003C\\/script\\u003E και μετακινήσεις"]', false)   // can't end the script early
            ->assertSee('x-data="folderPicker"', false);
    }

    public function test_tab_from_the_number_goes_to_the_date(): void
    {
        $this->setting('protocolValidate', 0);
        $html = $this->actingAs($this->admin())->get('/home')->assertOk()->getContent();

        // between the number and the date field nothing else can take the focus: the date's helper buttons are out
        // of the tab order (the year comes before the number and is out too)
        $between = substr($html, strpos($html, 'id="f-protocolnum"'), strpos($html, 'id="f-protocoldate"') - strpos($html, 'id="f-protocolnum"'));
        preg_match_all('/<(input|button|select|textarea|a)\b[^>]*>/', $between, $m);
        foreach (array_slice($m[0], 1) as $tag) {
            $this->assertMatchesRegularExpression('/tabindex="-1"|type="checkbox"/', $tag, "focusable before the date: $tag");
        }
    }

    /** The browser can't switch the form to a protocol the user may not see. */
    /**
     * R6d (owner, 2026-11-19): «Ελεύθερη επιλογή χρόνου διατήρησης» off → the retention is the folder's, in the form
     * too (it applied only in the inbox): the field cannot be changed and a value sent anyway is not used.
     */
    public function test_retention_follows_the_folder_unless_the_setting_allows_a_choice(): void
    {
        Storage::fake('local');
        \App\Models\Keepvalue::create(['fakelos' => 'Φ.960', 'keep' => 5, 'describe' => 'Πενταετία']);
        $save = function (string $thema) {
            return Livewire::actingAs($this->writer())->test(ProtocolForm::class)
                ->set('form.thema', $thema)->set('form.fakelos', 'Φ.960')->assertSet('form.keep', '5')
                ->set('form.keep', '20')
                ->set('uploads', [UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4 x')])
                ->call('save')->assertHasNoErrors();
        };

        $this->setting('allowUserChangeKeepSelect', 0);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)->assertSeeHtml('wire:model="form.keep" disabled');
        $save('Του φακέλου');
        $this->assertSame('5', (string) Protocol::where('thema', 'Του φακέλου')->firstOrFail()->attachments()->value('keep'));

        $this->setting('allowUserChangeKeepSelect', 1);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)->assertDontSeeHtml('wire:model="form.keep" disabled');
        $save('Δική μου επιλογή');
        $this->assertSame('20', (string) Protocol::where('thema', 'Δική μου επιλογή')->firstOrFail()->attachments()->value('keep'));
    }

    /**
     * Review of R6d: editing (or copying) a protocol whose files kept another retention than the folder's now: without
     * free choice the locked field showed the files' old value, while new files got the folder's.
     */
    public function test_a_locked_retention_shows_the_folders_when_editing_or_copying(): void
    {
        \App\Models\Keepvalue::create(['fakelos' => 'Φ.961', 'keep' => 5, 'describe' => 'Πενταετία']);
        $p = Protocol::factory()->number(7)->create(['fakelos' => 'Φ.961']);
        Attachment::factory()->create(['protocol_id' => $p->id, 'keep' => '20']);

        $this->setting('allowUserChangeKeepSelect', 0);
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])->assertSet('form.keep', '5');
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p, 'copy' => true])->assertSet('form.keep', '5');

        $this->setting('allowUserChangeKeepSelect', 1);
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])->assertSet('form.keep', '20');
    }

    /**
     * R2f (owner, 2026-11-19): a date out of order with the numbers around it, or after today, is a warning under the
     * date (as for a number that exists), when creating and when editing; it can still be saved.
     */
    public function test_a_date_out_of_order_or_in_the_future_is_a_warning_that_does_not_block(): void
    {
        $this->setting('allowWriterChangeDate', 1);
        $year = (int) now()->year;
        $base = now()->subDays(10)->startOfDay();
        foreach ([0, 2, 4] as $i => $plus) {
            Protocol::factory()->number(($i + 1) * 10)->create(['etos' => $year, 'protocoldate' => $base->copy()->addDays($plus)->toDateString()]);
        }
        $last = $base->copy()->addDays(4);

        // new: before the last protocol's date → warning; the last one's date → none; tomorrow → after today
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)->set('form.thema', 'Νέο')->set('form.fakelos', 'Φ.1');
        $form->set('form.protocoldate', $last->copy()->subDay()->format('d/m/Y'))
            ->assertSeeHtml('id="date-warning"')->assertSee('ο προηγούμενος (30) έχει '.$last->format('d/m/Y'));
        $form->set('form.protocoldate', $last->format('d/m/Y'))->assertDontSeeHtml('id="date-warning"');
        $form->set('form.protocoldate', now()->addDay()->format('d/m/Y'))->assertSee('Η ημερομηνία είναι μετά τη σημερινή.')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(now()->addDay()->toDateString(), Protocol::where('thema', 'Νέο')->firstOrFail()->dateOf('protocoldate')->toDateString(), 'saved anyway');

        // editing number 20: between 10 and 30 is fine; after 30's date → warning
        $twenty = Protocol::where('protocolnum', 20)->firstOrFail();
        $edit = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $twenty]);
        $edit->assertDontSeeHtml('id="date-warning"');
        $edit->set('form.protocoldate', $last->copy()->addDay()->format('d/m/Y'))
            ->assertSee('ο προηγούμενος (10) έχει '.$base->format('d/m/Y').' και ο επόμενος (30) '.$last->format('d/m/Y'));

        // whoever cannot change the date is not told
        $this->setting('allowWriterChangeDate', 0);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)->assertDontSeeHtml('id="date-warning"');
    }

    public function test_the_form_can_not_be_pointed_at_another_protocol(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $writer = $this->writer();
        $mine = Protocol::factory()->number(1)->create(['user_id' => $writer->id]);
        Protocol::factory()->number(2)->create(['thema' => 'Απόρρητο']);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $mine])->set('protocolId', $mine->id + 1);
    }

    /** Review of R1b: a reader calling the form's save directly can't register a protocol. */
    public function test_reader_can_not_register_through_the_form(): void
    {
        Livewire::actingAs($this->reader())->test(ProtocolForm::class)
            ->set('form.thema', 'Από αναγνώστη')->call('save')->assertDispatched('toast', type: 'error');
        $this->assertSame(0, Protocol::count());
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(\App\Services\Protocols\ProtocolWriter::class)->create($this->reader(), $this->protocolForm());
    }

    /** Review of R1b: the receipt can be sent (again) for a protocol already saved. */
    public function test_receipt_is_sent_for_an_existing_protocol(): void
    {
        $p = Protocol::factory()->number(4)->create();
        Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p])
            ->set('receiptEmail', 'λάθος')->call('sendReceipt')->assertHasErrors('receipt_email')
            ->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertHasNoErrors()->assertDispatched('toast', type: 'success');

        $this->assertCount(1, $this->sentMails());
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.test', $p->fresh()->paratiriseis);
        Livewire::actingAs($this->reader())->test(ProtocolForm::class, ['protocol' => $p])->assertDontSee('id="f-receipt"', false);
    }

    /**
     * R1x (owner, 2026-12-03): «σημειώνεται στις Παρατηρήσεις»: the note shows in the form's Παρατηρήσεις at once, and
     * a save made afterwards keeps it (it used to overwrite it with the text the form had before the receipt).
     */
    public function test_the_receipt_note_shows_in_the_form_and_survives_a_save(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(4)->create(['user_id' => $writer->id, 'paratiriseis' => 'Παλιά σημείωση']);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-03 14:30:05'));

        $form = Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertHasNoErrors();
        $note = 'Παλιά σημείωση, 03/12/2026 14:30:05 απόδειξη παραλαβής σε sender@example.test';
        $form->assertSet('form.paratiriseis', $note);
        $this->assertSame($note, $p->fresh()->paratiriseis);

        $form->set('form.thema', 'Άλλο θέμα')->call('save')->assertHasNoErrors();
        $this->assertSame($note, $p->fresh()->paratiriseis, 'a save after the receipt keeps the note');
        $this->assertSame('Άλλο θέμα', $p->fresh()->thema);
    }

    /**
     * Z33 (C6): only the form's own fields go to the writer. A key the browser adds to $form ($wire.set('form.email_date',
     * …)) used to win over the component's own: it dropped «Τόπος έκδοσης» from «Έλεγχοι καταχώρισης» and put its text
     * into the receipt («το μήνυμα που μας στείλατε στις …»).
     */
    public function test_keys_the_browser_adds_to_the_form_do_not_reach_the_writer(): void
    {
        $this->setting('protocolValidate', 1);

        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.email_date', 'κάποτε')
            ->set('form.thema', 'Εισερχόμενο χωρίς τόπο')->set('form.in_num', '12')
            ->set('form.in_date', now()->format('d/m/Y'))->set('form.in_arxi_ekdosis', 'Διεύθυνση')
            ->set('form.reply_to_email', 'sender@example.test')
            ->call('save')->assertHasErrors('in_topos_ekdosis');
        $this->assertSame(0, Protocol::count());

        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.email_date', 'κάποτε')->set('form.protocolnum_proposed', '5')
            ->set('form.thema', 'Με απόδειξη')->set('form.reply_to_email', 'sender@example.test')
            ->call('save')->assertHasNoErrors();
        $html = (string) $this->sentMails()->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringNotContainsString('κάποτε', $html, 'the receipt of a protocol, not of an e-mail');
    }
}
