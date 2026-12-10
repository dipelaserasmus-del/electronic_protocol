<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Z35 (P13, penetration test): «Ξεχάσατε τον κωδικό;» gave the same text for every address (Z03), but a known one took
 * about 200 ms longer (the token's hash and the e-mail sent before the answer), so the time told who has an account.
 * Now the answer is given before the address is even looked up: the links are sent after the response has gone.
 */
class ForgotPasswordTimingTest extends FeatureTestCase
{
    /** @return array{0: Request, 1: \Symfony\Component\HttpFoundation\Response, 2: list<string>} the queries made before the answer */
    private function ask(string $email): array
    {
        $kernel = $this->app->make(Kernel::class);
        $request = Request::create('http://localhost/password/email', 'POST', ['email' => $email],
            server: ['HTTP_REFERER' => 'http://localhost/password/resetForm']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $kernel->handle($request);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return [$request, $response, $queries];
    }

    public function test_the_answer_comes_before_the_address_is_looked_up_and_the_link_after(): void
    {
        Notification::fake();
        $user = User::factory()->writer()->create(['email' => 'known@example.test']);

        foreach (['nobody@example.test', 'known@example.test'] as $email) {   // the known one last: nothing is sent before its answer
            [$request, $response, $queries] = $this->ask($email);
            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame(ForgotPasswordController::SAME_ANSWER, $request->session()->get('status'));
            $this->assertSame([], array_values(array_filter($queries, fn (string $q) => preg_match('/\b(users|password_resets|audit_entries)\b/', $q))),
                "$email: nothing about the address before the answer, so both take the same time");
            Notification::assertNothingSent();
            $this->assertSame(0, DB::table('password_resets')->count());

            $this->app->make(Kernel::class)->terminate($request, $response);   // PHP-FPM: after the browser has the answer
        }
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertCount(1);
        $this->assertSame(1, DB::table('password_resets')->count());
        $requested = \App\Models\AuditEntry::where('action', 'password_reset_requested')->get();
        $this->assertTrue($requested->contains(fn ($e) => (int) $e->entity_id === $user->id), 'the history still has the link sent');
        $this->assertTrue($requested->contains(fn ($e) => ($e->context['typed'] ?? null) === 'nobody@example.test'), 'and the unknown address');
    }

    public function test_a_mail_server_failure_after_the_answer_is_logged_not_shown_and_the_next_account_still_gets_its_link(): void
    {
        $first = User::factory()->writer()->create(['email' => 'shared@example.test']);
        $second = User::factory()->reader()->create(['email' => 'shared@example.test']);
        $broker = \Mockery::mock(\Illuminate\Contracts\Auth\PasswordBroker::class);
        $broker->shouldReceive('sendResetLink')->once()->with(['username' => $first->username])->andThrow(new \RuntimeException('SMTP down'));
        $broker->shouldReceive('sendResetLink')->once()->with(['username' => $second->username])->andReturn(\Illuminate\Support\Facades\Password::RESET_LINK_SENT);
        \Illuminate\Support\Facades\Password::shouldReceive('broker')->andReturn($broker);
        $this->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, $handler = \Mockery::spy($this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)));

        $this->from('/password/resetForm')->post('/password/email', ['email' => 'shared@example.test'])
            ->assertRedirect('/password/resetForm')->assertSessionHas('status', ForgotPasswordController::SAME_ANSWER);

        $handler->shouldHaveReceived('report')->withArgs(fn ($e) => $e instanceof \RuntimeException && $e->getMessage() === 'SMTP down');
        $this->assertTrue(\App\Models\AuditEntry::where('action', 'password_reset_requested')->where('entity_id', $second->id)->exists(),
            'the second account still got its link');
    }
}
