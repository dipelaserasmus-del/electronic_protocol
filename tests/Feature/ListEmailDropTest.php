<?php

namespace Tests\Feature;

use App\Livewire\ListEmailDrop;
use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

/**
 * R7f (owner, 2026-12-08): an e-mail file (.eml) dropped on the protocol list → «new protocol from it?» → Νέο opens
 * filled in from it, as if it had been dropped there (ListEmailDrop → a cache entry per user → ProtocolFormController::create →
 * ProtocolForm::takeListEmail()).
 */
class ListEmailDropTest extends FeatureTestCase
{
    private function eml(string $fixture = '04-multiple-attachments.eml', ?string $as = null): UploadedFile
    {
        $raw = (string) file_get_contents(base_path("tests/fixtures/emails/synthetic/$fixture"));
        return UploadedFile::fake()->createWithContent($as ?? $fixture, $raw);
    }

    /** the list hands the e-mail over: the name of the temporary file kept for the user */
    private function handed($user): ?string
    {
        return Cache::get(ListEmailDrop::key($user->id));
    }

    private function dropOnList($user, UploadedFile $file)
    {
        return Livewire::actingAs($user)->test(ListEmailDrop::class)->set('email', $file);
    }

    public function test_the_list_offers_it_only_to_users_who_may_create_protocols(): void
    {
        foreach (['writer', 'assigner', 'manager', 'admin'] as $role) {
            $this->actingAs($this->{$role}())->get('/home/list')->assertOk()->assertSee('list-email-dialog', false);
        }
        $this->actingAs($this->reader())->get('/home/list')->assertOk()->assertDontSee('list-email-dialog', false);
    }

    public function test_readers_neither_upload_nor_hand_over_an_email(): void
    {
        $reader = $this->reader();
        Livewire::actingAs($reader)->test(ListEmailDrop::class)
            ->call('_startUpload', 'email', [['name' => 'a.eml', 'size' => 10, 'type' => 'message/rfc822']], false)
            ->assertForbidden();

        // the hand-over checks again (e.g. the user became a reader after the upload started)
        $writer = $this->writer();
        $this->dropOnList($writer, $this->eml());
        $drop = new ListEmailDrop();
        $drop->email = TemporaryUploadedFile::createFromLivewire(Cache::pull(ListEmailDrop::key($writer->id)));
        $this->actingAs($reader);
        try {
            $drop->updatedEmail();
            $this->fail('a reader handed an e-mail over');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull($this->handed($reader));
    }

    public function test_a_dropped_email_opens_the_new_form_filled_in_as_a_drop_there_does(): void
    {
        $me = $this->writer();
        $this->dropOnList($me, $this->eml(as: 'Αποστολή.eml'))->assertHasNoErrors()->assertRedirect(url('/home'))
            ->assertNotDispatched('list-email-refused');
        $name = $this->handed($me);
        $this->assertIsString($name);
        $this->assertTrue(ListEmailDrop::stored($name) !== null);

        // the new protocol page takes it once: the form is opened empty and filled right after (takeListEmail)
        // not on another page: a protocol's own page or a copy leave it for Νέο; nor for another user (a shared computer)
        $other = Protocol::factory()->number(7)->create();
        $this->actingAs($me)->get('/home/'.$other->id.'/1')->assertOk()->assertDontSee('data-list-email', false);
        $this->actingAs($this->writer())->get('/home')->assertOk()->assertDontSee('data-list-email', false);
        $this->assertSame($name, $this->handed($me));
        $this->actingAs($me)->get('/home')->assertOk()->assertSee('data-list-email', false);
        $this->assertNull($this->handed($me), 'taken once');
        $this->actingAs($me)->get('/home')->assertOk()->assertDontSee('data-list-email', false);

        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['listEmail' => $name]);
        $this->assertSame('', $form->get('form.thema'), 'nothing filled before the page asks: the filled fields are unsaved changes');
        $form->call('takeListEmail')->assertHasNoErrors();
        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $form->get('form.thema'));
        $this->assertSame('02/11/2026', $form->get('form.in_date'));
        $this->assertSame('ΚΕΠΕΑ Δοκιμής <kepa@example.test>', $form->get('form.in_arxi_ekdosis'));
        $this->assertSame(['Αποστολή.eml', 'Πίνακας Α.pdf', 'σάρωση_001.png', 'κατάσταση.csv'],
            array_map(fn ($f) => $f->getClientOriginalName(), array_values((array) $form->get('uploads'))));
        $form->assertSee('συμπληρώθηκαν: Θέμα')->assertSee('Προστέθηκαν 3 συνημμένα του.')->assertDispatched('form-email-filled');
        $this->assertSame('', $form->get('listEmailFile'));
        $this->assertSame(1, Protocol::count(), 'only filled in (the one there is the copied one): nothing is saved until Αποθήκευση');

        // once: asking again changes nothing
        $form->call('takeListEmail');
        $this->assertCount(4, (array) $form->get('uploads'));

        // and it is saved as one dropped on Νέο
        $form->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();
        $saved = Protocol::where('id', '!=', $other->id)->firstOrFail();
        $this->assertSame('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο', $saved->thema);
        $this->assertSame(['Αποστολή.eml', 'Πίνακας Α.pdf', 'σάρωση_001.png', 'κατάσταση.csv'],
            $saved->attachments()->orderBy('id')->pluck('name')->all());
    }

    public function test_only_an_eml_is_taken_and_unsafe_files_are_refused_in_the_dialog(): void
    {
        $me = $this->writer();
        $this->dropOnList($me, UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4'))
            ->assertDispatched('list-email-refused', message: 'Εδώ γίνεται δεκτό μόνο ένα email αποθηκευμένο ως αρχείο .eml.')
            ->assertNoRedirect();
        // R1y: a web page named .eml is refused, as on Νέο
        $this->dropOnList($me, UploadedFile::fake()->createWithContent('σελίδα.eml', "<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>"))
            ->assertDispatched('list-email-refused', fn ($event, $params) => str_contains($params['message'], 'δεν επιτρέπεται'))
            ->assertNoRedirect();
        $this->assertNull($this->handed($me));
    }

    public function test_a_later_drop_replaces_one_not_taken_and_removes_its_file(): void
    {
        $me = $this->writer();
        $this->dropOnList($me, $this->eml());
        $first = $this->handed($me);
        $this->dropOnList($me, $this->eml('11-outlook-winmail-dat.eml'));
        $second = $this->handed($me);
        $this->assertNotSame($first, $second);
        $this->assertNull(ListEmailDrop::stored($first), 'the first is not left behind');
        $this->assertNotNull(ListEmailDrop::stored($second));
    }

    public function test_the_hand_over_cannot_be_changed_or_pointed_elsewhere(): void
    {
        $me = $this->writer();
        $this->dropOnList($me, $this->eml());
        $name = $this->handed($me);

        // locked: the browser cannot name another file
        $this->expectExceptionMessageMatches('/locked/i');
        Livewire::actingAs($me)->test(ProtocolForm::class)->set('listEmailFile', $name);
    }

    public function test_a_name_with_folders_a_copy_or_a_missing_file_fill_nothing(): void
    {
        $me = $this->writer();
        foreach (['../../.env', 'a/b.eml', '..'] as $bad) {
            $this->assertSame('', Livewire::actingAs($me)->test(ProtocolForm::class, ['listEmail' => $bad])->get('listEmailFile'), $bad);
        }
        // the stored value is checked as well before it reaches the page
        Cache::put(ListEmailDrop::key($me->id), '../x.eml');
        $this->actingAs($me)->get('/home')->assertOk()->assertDontSee('data-list-email', false);

        // a copy as new is not a drop on the list
        $this->dropOnList($me, $this->eml());
        $name = $this->handed($me);
        $source = Protocol::factory()->number(1)->create(['thema' => 'Πρωτότυπο']);
        $copy = Livewire::actingAs($me)->test(ProtocolForm::class, ['protocol' => $source, 'copy' => true, 'listEmail' => $name]);
        $this->assertSame('', $copy->get('listEmailFile'));

        // the temporary file gone (cleaned up meanwhile): said, nothing filled
        ListEmailDrop::stored($name)->delete();
        $form = Livewire::actingAs($me)->test(ProtocolForm::class, ['listEmail' => $name])->call('takeListEmail');
        $this->assertSame('', $form->get('form.thema'));
        $form->assertSee('Το email που ρίξατε στη λίστα δεν βρέθηκε πια.');
    }

    /**
     * review: the name is not kept in the session, which each request writes back whole when it ends: a request that
     * started before the drop (the list's refresh) and ended after it would have dropped it
     */
    public function test_a_request_alongside_does_not_lose_the_hand_over(): void
    {
        $me = $this->writer();
        $this->dropOnList($me, $this->eml());
        session()->flush();   // what a request that read the session before the drop writes back
        $this->actingAs($me)->get('/home')->assertOk()->assertSee('data-list-email', false);
    }
}
