<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Livewire\PrintPage;
use App\Livewire\SettingsPage;
use App\Models\Protocol;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\Protocols\ProtocolWriter;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** Z03: the findings of the final security review, each fixed and kept fixed. */
class SecurityReviewTest extends FeatureTestCase
{
    /** Saving, or «Διεκπεραιώθηκε», no longer hands the protocol (and its rights) to the one who saved it */
    public function test_the_registrant_stays_whoever_saves(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);   // own entries only
        $this->setting('limitProtocolAccessList', 1);
        [$creator, $handler] = [$this->writer(), $this->writer()];
        $p = Protocol::factory()->number(1)->assignedTo($handler)->create(['user_id' => $creator->id, 'thema' => 'Αρχικό', 'fakelos' => 'Φ.1']);

        $this->saveProtocol($handler, ['protocolnum' => 1, 'etos' => $p->etos, 'protocoldate' => $p->protocoldate->format('d/m/Y'),
            'thema' => 'Αρχικό', 'out_date' => now()->format('d/m/Y'), 'out_to' => 'Δήμος', 'out_perilipsi' => 'Απάντηση',
            'diekp_date' => now()->format('d/m/Y')], $p);
        $this->assertSame($creator->id, (int) $p->fresh()->user_id, 'a save by the handler');
        $other = Protocol::factory()->number(2)->assignedTo($handler)->create(['user_id' => $creator->id, 'fakelos' => 'Φ.1']);
        app(ProtocolWriter::class)->markDone($handler, $other, now()->format('d/m/Y'));
        $this->assertSame($creator->id, (int) $other->fresh()->user_id, '«Διεκπεραιώθηκε»');

        // the handler did not gain the head of the protocol, the creator still sees and edits it
        $this->assertSame('Αρχικό', $p->fresh()->thema);
        $this->actingAs($creator)->get('/home/'.$p->id)->assertOk();
        $this->assertSaveForbidden(fn () => $this->saveProtocol($handler, ['protocolnum' => 1, 'thema' => 'Άλλο θέμα'], $p));
    }

    /** «Διεκπεραιώθηκε» keeps the form's rules (the button was hidden, the action could still be called) */
    public function test_marking_done_follows_the_edit_rules(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $writer->id]);
        $this->setting('allowWriterUpdateProtocol', 0);   // nobody edits

        $this->assertSaveForbidden(fn () => app(ProtocolWriter::class)->markDone($writer, $p, now()->format('d/m/Y')));
        Livewire::actingAs($writer)->test(\App\Livewire\ProtocolForm::class, ['protocol' => $p])
            ->set('form.diekp_date', now()->format('d/m/Y'))->call('markDone')->assertForbidden();
        $this->assertNull($p->fresh()->diekp_date);
    }

    public function test_the_print_page_s_attachments_flag_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->reader())->test(PrintPage::class)->set('mayPrintAttachments', true);
    }

    public function test_an_administrator_page_left_open_after_a_demotion_refuses(): void
    {
        $admin = $this->admin();
        $page = Livewire::actingAs($admin)->test(SettingsPage::class)->assertOk();
        $admin->forceFill(['role_id' => Role::where('role', 'Συγγραφέας')->value('id')])->save();
        $admin->refresh();   // as the next request would read the user again
        $page->call('show', 'office')->assertForbidden();
    }

    /**
     * The reset link is built from APP_URL, not from the Host the request came with. Z35 (P7): a name the server does
     * not answer to is refused before this (TrustedHostsTest); one of its other names (APP_EXTRA_HOSTS) is not copied.
     */
    public function test_the_reset_link_points_at_this_site_whatever_host_was_asked(): void
    {
        Notification::fake();
        config(['app.url' => 'http://protocol.school.test', 'app.extra_hosts' => ['other-name.example']]);
        $user = User::factory()->writer()->create(['email' => 'teacher@example.test']);

        $this->withServerVariables(['HTTP_HOST' => 'other-name.example'])->post('http://other-name.example/password/email', ['email' => 'teacher@example.test'])
            ->assertRedirect();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            $url = $n->toMail($user)->actionUrl;
            $this->assertStringStartsWith('http://protocol.school.test/password/reset?token=', $url);

            return ! str_contains($url, 'other-name.example');
        });
    }

    public function test_the_reset_form_does_not_tell_who_has_an_account(): void
    {
        User::factory()->writer()->create(['email' => 'known@example.test']);
        $known = $this->from('/password/resetForm')->post('/password/email', ['email' => 'known@example.test']);
        $unknown = $this->from('/password/resetForm')->post('/password/email', ['email' => 'nobody@example.test']);
        $again = $this->from('/password/resetForm')->post('/password/email', ['email' => 'known@example.test']);   // throttled by the broker

        foreach ([$known, $unknown, $again] as $response) {
            $response->assertRedirect('/password/resetForm')->assertSessionHas('status', ForgotPasswordController::SAME_ANSWER)
                ->assertSessionHasNoErrors();
        }
    }

    public function test_the_backups_folder_is_not_a_protocol_folder(): void
    {
        $writer = $this->writer();
        foreach (['backups', 'Backups', 'backups/x'] as $folder) {
            $this->assertArrayHasKey('fakelos', $this->saveErrors(fn () => $this->saveProtocol($writer, ['fakelos' => $folder])), $folder);
        }
        $this->saveProtocol($writer, ['fakelos' => 'Φ.1']);
        $this->assertSame(1, Protocol::count());
    }

    public function test_debug_is_off_unless_asked_and_reset_tokens_stay_out_of_the_log(): void
    {
        $this->assertStringContainsString("env('APP_DEBUG', false)", file_get_contents(config_path('app.php')));

        $this->app->instance('request', \Illuminate\Http\Request::create('/password/reset?token=SECRET123&email=a@example.test'));
        $context = (fn () => $this->context())->call(app(\Illuminate\Contracts\Debug\ExceptionHandler::class));
        $this->assertStringNotContainsString('SECRET123', $context['url']);
        $this->assertStringContainsString('token=***', $context['url']);
    }
}
