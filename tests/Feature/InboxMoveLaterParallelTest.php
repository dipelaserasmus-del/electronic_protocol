<?php

namespace Tests\Feature;

use App\Models\InboxMove;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Mail\InboxMover;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeMailbox;

/**
 * R5zk: several users registering the same e-mail at the same moment, each in a process of its own with a cache of its
 * own: only the database keeps them apart. The rows are committed (other processes must see them), so the next test
 * class starts from a fresh database.
 */
class InboxMoveLaterParallelTest extends FeatureTestCase
{
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::setUp();
        foreach (['defaultImapEmail' => 'default', 'protocolValidate' => 0, 'inboxMoveLater' => '1', 'yearInUse' => now()->year] as $k => $v) {
            $this->setting($k, $v);
        }
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /** @param list<int> $uids one process for each @return list<string> */
    private function together(array $uids, array $env = []): array
    {
        $start = microtime(true) + 4;
        $running = [];
        foreach ($uids as $uid) {
            $user = User::factory()->writer()->create();
            $c = config('database.connections.'.config('database.default'));
            $p = proc_open([PHP_BINARY, base_path('tests/Support/register-email.php'), (string) $user->id, (string) $uid, (string) $start, Storage::path('')],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env + ['APP_ENV' => 'testing', 'DB_DATABASE' => $c['database'], 'DB_HOST' => $c['host']] + getenv());
            $running[] = [$p, $pipes];
        }
        $out = [];
        foreach ($running as [$p, $pipes]) {
            $out[] = trim(stream_get_contents($pipes[1]));
            $errors = trim(stream_get_contents($pipes[2]));
            proc_close($p);
            $this->assertSame('', $errors);
        }

        return $out;
    }

    public function test_the_same_email_by_six_users_at_once_is_one_protocol(): void
    {
        $out = $this->together([1, 1, 1, 1, 1, 1]);
        sort($out);
        $this->assertSame(['already', 'already', 'already', 'already', 'already', 'ok 1'], $out);
        $this->assertSame(1, Protocol::count());
        $this->assertSame(1, InboxMove::where('status', InboxMove::PENDING)->count());

        // and no number was used by the five
        $out = $this->together([2, 3, 4, 5]);
        sort($out);
        $this->assertSame(['ok 2', 'ok 3', 'ok 4', 'ok 5'], $out, 'different e-mails do not wait for each other');
    }

    public function test_a_request_killed_before_its_files_are_stored_is_never_moved_by_itself(): void
    {
        $this->assertSame([''], $this->together([1], ['DIE' => '1']));
        $row = InboxMove::sole();
        $this->assertSame(InboxMove::SAVING, $row->status);
        $this->assertSame(1, Protocol::count());
        $this->assertSame(['already'], $this->together([1]), 'and not registered a second time');

        $mailbox = FakeMailbox::install($this->app);
        $mailbox->messages[1] = 'From: a@example.test';
        $this->travel(InboxMover::CUT_OFF_MINUTES + 1)->minutes();
        app(InboxMover::class)->run();
        $this->assertSame(InboxMove::CHECK, $row->fresh()->status);
        $this->assertStringContainsString('ελέγξτε τα συνημμένα', $row->fresh()->error);
        $this->assertSame([], $mailbox->moves);
    }
}
