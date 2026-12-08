<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base for HTTP-level tests: fresh MySQL schema + the standard seed (roles, settings, folders),
 * fake file storage, no outgoing network calls.
 */
abstract class FeatureTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // AR05: no test reaches the network (ΑΡΙΑΔΝΗ's count is the application's first outgoing call): Http::fake it
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        // all mailers write to memory (the internal-notification mailer is SMTP in real use)
        config(['mail.default' => 'array', 'mail.mailers.intra-mail' => ['transport' => 'array']]);
        // the "check for updates" call goes to GitHub on page load; never in tests
        Config::setConfigValueOf('updatesAutoCheck', 0);
        // AppServiceProvider shares settings with all views at boot; on a brand-new test database the
        // tables didn't exist yet at that moment, so share them again now that they are seeded.
        (new \App\Providers\AppServiceProvider($this->app))->boot();
        // the dev stack's storage folder is shared with the tests: keep its registration marker
        $marker = storage_path('conf/.denyregister');
        $this->savedMarker = file_exists($marker) ? file_get_contents($marker) : null;
        @unlink($marker);
    }

    private ?string $savedMarker = null;

    protected function tearDown(): void
    {
        $marker = storage_path('conf/.denyregister');
        @unlink($marker);
        if ($this->savedMarker !== null) {
            file_put_contents($marker, $this->savedMarker);
        }
        parent::tearDown();
    }

    /** Messages "sent" through a mailer configured with the array transport */
    protected function sentMails(?string $mailer = null): \Illuminate\Support\Collection
    {
        return app('mail.manager')->mailer($mailer)->getSymfonyTransport()->messages();
    }

    protected function admin(): User { return User::factory()->admin()->create(); }
    protected function manager(): User { return User::factory()->manager()->create(); }   // S08 Υπεύθυνος Πρωτοκόλλου
    protected function assigner(): User { return User::factory()->assigner()->create(); }
    protected function writer(): User { return User::factory()->writer()->create(); }
    protected function reader(): User { return User::factory()->reader()->create(); }

    protected function setting(string $key, mixed $value): void
    {
        Config::setConfigValueOf($key, $value);
    }

    /** Every field of a protocol, with empty defaults (ProtocolWriter's input, as the form gives it) */
    protected function protocolForm(array $overrides = []): array
    {
        return array_merge([
            'protocolnum' => '',
            'protocoldate' => now()->format('d/m/Y'),
            'etos' => now()->format('Y'),
            'fakelos' => '',
            'thema' => 'Δοκιμαστικό θέμα',
            'in_num' => '', 'in_date' => '', 'in_topos_ekdosis' => '', 'in_arxi_ekdosis' => '',
            'in_paraliptis' => '', 'diekp_eos' => '', 'in_perilipsi' => '',
            'out_date' => '', 'diekp_date' => '', 'sxetiko' => '', 'out_to' => '', 'out_perilipsi' => '',
            'keywords' => '', 'paratiriseis' => '',
            'keep' => '',
            'sendEmailTo' => '', 'reply_to_email' => '',
        ], $overrides);
    }

    /**
     * Z01c: a protocol saved as the form saves it, straight through ProtocolWriter (the old form's POST /home is gone):
     * $fields over protocolForm()'s; files as att1, att2 … with their ada1, ada2 … (as that form posted them). A new
     * protocol when $protocol is null. Refused saves throw (ValidationException, AuthorizationException): see
     * saveErrors() and assertSaveForbidden().
     */
    protected function saveProtocol(User $user, array $fields = [], ?\App\Models\Protocol $protocol = null): \App\Services\Protocols\SaveResult
    {
        $this->actingAs($user);
        $input = $this->protocolForm($fields);
        $rows = [];
        foreach ($input as $key => $value) {
            if (preg_match('/^(att|ada)(\d+)$/', (string) $key, $m)) {
                $rows[(int) $m[2]][$m[1] === 'att' ? 'file' : 'ada'] = $value;
                unset($input[$key]);
            }
        }
        ksort($rows);
        $files = array_values(array_map(fn ($r) => ['file' => $r['file'] ?? null, 'ada' => $r['ada'] ?? null], $rows));
        $writer = app(\App\Services\Protocols\ProtocolWriter::class);

        // read again, as a request would (a test may have changed the row behind the model's back)
        return $protocol ? $writer->update($user, $protocol->fresh(), $input, $files) : $writer->create($user, $input, $files);
    }

    /**
     * The messages of a save that is refused, field => first message; fails if it was saved.
     *
     * @return array<string, string>
     */
    protected function saveErrors(callable $save): array
    {
        try {
            $save();
        } catch (\Illuminate\Validation\ValidationException $e) {
            return array_map(fn (array $messages) => $messages[0], $e->errors());
        }
        $this->fail('the save was not refused');
    }

    /** A save the user may not make (the policy or the role refuses it); fails if it was saved */
    protected function assertSaveForbidden(callable $save): void
    {
        try {
            $save();
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('the save was not refused');
    }
}
