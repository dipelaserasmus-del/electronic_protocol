<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * R1r (owner, 2026-12-01): an e-mail file (.eml) chosen or dropped in the new protocol form fills the form in as the inbox
 * does; the user checks it and saves (App\Services\Mail\EmailUpload, ProtocolForm::fillFromEmail()).
 */
class EmailUploadFormTest extends FeatureTestCase
{
    private function eml(string $fixture, ?string $as = null): UploadedFile
    {
        $raw = (string) file_get_contents(base_path("tests/fixtures/emails/synthetic/$fixture"));
        return UploadedFile::fake()->createWithContent($as ?? $fixture, $raw);
    }

    /** @return list<string> the names of the form's new files */
    private function uploads($form): array
    {
        return array_map(fn ($f) => $f->getClientOriginalName(), array_values((array) $form->get('uploads')));
    }

    public function test_an_eml_fills_the_new_form_in_as_the_inbox_and_adds_its_attachments(): void
    {
        $this->setting('protocolValidate', 1);
        $me = $this->writer();
        $form = Livewire::actingAs($me)->test(ProtocolForm::class)
            ->set('picked', [$this->eml('04-multiple-attachments.eml', 'Αποστολή.eml')])->assertHasNoErrors();

        // the inbox's values (EmailRegistration::defaults): subject, the time and date sent, sender, the user, the text
        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $form->get('form.thema'));
        $this->assertSame('12:15:00', $form->get('form.in_num'));   // 10:15 UTC in Athens
        $this->assertSame('02/11/2026', $form->get('form.in_date'));
        $this->assertSame('ΚΕΠΕΑ Δοκιμής <kepa@example.test>', $form->get('form.in_arxi_ekdosis'));
        $this->assertSame($me->name, $form->get('form.in_paraliptis'));
        $this->assertStringStartsWith('Συνημμένα θα βρείτε 3 αρχεία.', $form->get('form.in_perilipsi'));
        $this->assertSame('παρελήφθη με email', $form->get('form.paratiriseis'));
        $this->assertSame(['Αποστολή.eml', 'Πίνακας Α.pdf', 'σάρωση_001.png', 'κατάσταση.csv'], $this->uploads($form));
        $form->assertSee('συμπληρώθηκαν: Θέμα, Παρατηρήσεις, Αριθμός εισερχομένου')->assertSee('Προστέθηκαν 3 συνημμένα του.')
            ->assertSee('Ελέγξτε τη φόρμα και πατήστε Αποθήκευση.');
        $this->assertSame(0, Protocol::count(), 'only filled in: nothing is saved until Αποθήκευση');

        // saved as it is: no Τόπος έκδοσης asked for (an e-mail has none, as in the inbox), the e-mail and its files kept
        $form->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();
        $p = Protocol::firstOrFail();
        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $p->thema);
        $this->assertSame('ΚΕΠΕΑ Δοκιμής <kepa@example.test>', $p->in_arxi_ekdosis);
        $names = $p->attachments()->orderBy('id')->pluck('name')->all();
        $this->assertSame(['Αποστολή.eml', 'Πίνακας Α.pdf', 'σάρωση_001.png', 'κατάσταση.csv'], $names);
        $pdf = $p->attachments()->where('name', 'Πίνακας Α.pdf')->firstOrFail();
        $this->assertStringStartsWith('%PDF', Storage::get($pdf->savedPath));
    }

    public function test_what_the_user_typed_stays_and_the_form_can_be_changed_before_saving(): void
    {
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Δικό μου θέμα')
            ->set('picked', [$this->eml('04-multiple-attachments.eml')]);

        $this->assertSame('Δικό μου θέμα', $form->get('form.thema'));
        $this->assertSame('02/11/2026', $form->get('form.in_date'));
        $form->assertDontSee('συμπληρώθηκαν: Θέμα');

        $form->set('form.in_arxi_ekdosis', 'ΚΕΠΕΑ')->call('removeUpload', 3)->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();
        $p = Protocol::firstOrFail();
        $this->assertSame(['Δικό μου θέμα', 'ΚΕΠΕΑ'], [$p->thema, $p->in_arxi_ekdosis]);
        $this->assertSame(3, $p->attachments()->count(), 'the e-mail and the two attachments kept');
    }

    public function test_without_the_eml_the_form_is_an_ordinary_one_again(): void
    {
        $this->setting('protocolValidate', 1);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [$this->eml('04-multiple-attachments.eml')])
            ->call('removeUpload', 0)
            ->call('save')->assertHasErrors('in_topos_ekdosis');   // the e-mail's date went with its file
        $this->assertSame(0, Protocol::count());
    }

    public function test_the_receipt_goes_to_the_sender_only_on_a_click(): void
    {
        Mail::fake();
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [$this->eml('04-multiple-attachments.eml')]);
        $this->assertSame('', $form->get('form.reply_to_email'));
        $form->assertSee('Στον αποστολέα του email: kepa@example.test');

        $form->call('useEmailReplyTo');
        $this->assertSame('kepa@example.test', $form->get('form.reply_to_email'));
        $form->assertDontSee('Στον αποστολέα του email');
    }

    /** review of R1r: two e-mails never mix: the date and the receipt address are those of the e-mail that filled the form */
    public function test_a_second_eml_is_only_attached_while_the_first_fills_the_form(): void
    {
        Mail::fake();
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [$this->eml('04-multiple-attachments.eml', 'πρώτο.eml'), $this->eml('11-outlook-winmail-dat.eml', 'δεύτερο.eml')]);

        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $form->get('form.thema'));
        $this->assertSame('kepa@example.test', $form->get('emailReplyTo'));
        $this->assertSame('02/11/2026 12:15:00', $form->get('emailDate'));
        $this->assertSame(['πρώτο.eml', 'Πίνακας Α.pdf', 'σάρωση_001.png', 'κατάσταση.csv', 'δεύτερο.eml'], $this->uploads($form));
        $form->assertSee('επισυνάφθηκε χωρίς να αλλάξει η φόρμα');

        // the first removed: its date and address go with it; the second, dropped again, fills only what is empty
        $form->call('removeUpload', 0);
        $this->assertNull($form->get('emailDate'));
        $form->assertDontSee('Στον αποστολέα του email');
        $form->set('picked', [$this->eml('11-outlook-winmail-dat.eml', 'τρίτο.eml')]);
        $this->assertSame('outlook@example.test', $form->get('emailReplyTo'));
        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $form->get('form.thema'), 'typed / filled fields stay');

        // removing another file leaves the e-mail that filled the form in place
        $form->call('removeUpload', 0);
        $this->assertSame('outlook@example.test', $form->get('emailReplyTo'));
    }

    /** R1s (owner, 2026-12-01): the browser is told to bring the note at the top of the form into view */
    public function test_the_page_is_told_to_show_the_note(): void
    {
        $me = $this->writer();
        Livewire::actingAs($me)->test(ProtocolForm::class)
            ->set('picked', [UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4 x')])
            ->assertNotDispatched('form-email-filled')
            ->set('picked', [$this->eml('04-multiple-attachments.eml')])
            ->assertDispatched('form-email-filled');

        $p = Protocol::factory()->number(1)->create(['user_id' => $me->id]);
        Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('picked', [$this->eml('04-multiple-attachments.eml')])
            ->assertNotDispatched('form-email-filled');   // a saved protocol: only attached, no note
    }

    public function test_winmail_files_are_added_instead_of_it(): void
    {
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [$this->eml('11-outlook-winmail-dat.eml')]);

        $this->assertSame('Αίτηση μετακίνησης (Outlook winmail)', $form->get('form.thema'));
        $names = $this->uploads($form);
        $this->assertNotContains('winmail.dat', $names);
        $this->assertGreaterThan(1, count($names));
    }

    public function test_an_attachment_that_runs_code_is_refused_and_the_rest_is_filled_in(): void
    {
        $raw = "From: Αποστολέας <a@example.test>\r\nSubject: Με πρόγραμμα\r\nDate: Tue, 01 Dec 2026 09:00:00 +0200\r\n"
            ."MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nΚείμενο\r\n"
            ."--b\r\nContent-Type: application/octet-stream\r\nContent-Disposition: attachment; filename=\"run.vbs\"\r\n\r\nMsgBox 1\r\n"
            ."--b\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=\"note.txt\"\r\n\r\nσημείωμα\r\n--b--\r\n";
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [UploadedFile::fake()->createWithContent('m.eml', $raw)])->assertHasErrors('picked');

        $this->assertSame('Με πρόγραμμα', $form->get('form.thema'));
        $this->assertSame(['m.eml', 'note.txt'], $this->uploads($form));
    }

    /** review of R1r: an e-mail's two attachments with the same name are both kept (the second «name (2).ext») */
    public function test_attachments_with_the_same_name_are_both_kept(): void
    {
        $raw = "From: a@example.test\r\nSubject: Δύο εικόνες\r\nDate: Tue, 01 Dec 2026 09:00:00 +0200\r\nMIME-Version: 1.0\r\n"
            ."Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nΚείμενο\r\n"
            ."--b\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=\"image001.txt\"\r\n\r\nfirst\r\n"
            ."--b\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=\"image001.txt\"\r\n\r\nsecond\r\n--b--\r\n";
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [UploadedFile::fake()->createWithContent('m.eml', $raw)])
            ->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();

        $files = Protocol::firstOrFail()->attachments()->where('name', 'image001.txt')->orderBy('id')->get();
        $this->assertCount(2, $files);
        $this->assertNotSame($files[0]->savedPath, $files[1]->savedPath);
        $this->assertSame(['first', 'second'], $files->map(fn ($f) => trim(Storage::get($f->savedPath)))->all());
    }

    /** the same for two files of the same name dropped in one form (it was so before R1r too) */
    public function test_two_dropped_files_with_the_same_name_are_both_kept(): void
    {
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Δύο ίδια ονόματα')
            ->set('picked', [UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4 ένα'),
                UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4 δύο')])
            ->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();

        $files = Protocol::firstOrFail()->attachments()->orderBy('id')->get();
        $this->assertSame(['%PDF-1.4 ένα', '%PDF-1.4 δύο'], $files->map(fn ($f) => Storage::get($f->savedPath))->all());
    }

    public function test_a_file_named_eml_that_is_not_an_email_is_only_attached(): void
    {
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [UploadedFile::fake()->createWithContent('σημειώσεις.eml', "απλό κείμενο\nδεύτερη γραμμή\n")]);

        $this->assertSame('', $form->get('form.thema'));
        $this->assertSame(['σημειώσεις.eml'], $this->uploads($form));
        $form->assertSee('δεν διαβάστηκε ως email');
    }

    public function test_an_eml_added_to_a_saved_protocol_is_only_attached(): void
    {
        $me = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $me->id, 'thema' => 'Αποθηκευμένο', 'in_arxi_ekdosis' => null]);
        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('picked', [$this->eml('04-multiple-attachments.eml')]);

        $this->assertSame('', (string) $form->get('form.in_arxi_ekdosis'));
        $this->assertSame(['04-multiple-attachments.eml'], $this->uploads($form));
        $form->assertDontSee('id="email-filled"', false);
    }

    /** the e-mail's date is not the browser's to set */
    public function test_the_email_date_can_not_be_set_from_the_browser(): void
    {
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)->set('emailDate', '01/01/2020 00:00:00');
    }
}
