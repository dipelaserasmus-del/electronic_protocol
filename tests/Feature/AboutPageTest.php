<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AppVersion;
use App\Support\Manual;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** W06 (owner, 2026-12-13): «Πληροφορίες» links to the manual and tells signed-in users the installed version. */
class AboutPageTest extends FeatureTestCase
{
    private const COMMIT = '0123456789abcdef0123456789abcdef01234567';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/about-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->folder.'/.git');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** The version as a code folder of its own gives it, whatever repository the tests run in. */
    private function labelOf(?string $commit): ?string
    {
        if ($commit !== null) {
            file_put_contents($this->folder.'/.git/HEAD', $commit."\n");
        }
        $base = base_path();
        $this->app->setBasePath($this->folder);
        try {
            return AppVersion::label();
        } finally {
            $this->app->setBasePath($base);
        }
    }

    public function test_the_manual_is_linked_for_visitors_and_signed_in_users(): void
    {
        $this->assertNotNull(Manual::url(), 'the built manual is committed (W04)');
        $link = 'href="'.Manual::url().'"';
        $this->get('/about')->assertOk()->assertSee('id="about-manual"', false)->assertSee($link, false);
        $this->actingAs(User::factory()->reader()->create())->get('/about')->assertOk()
            ->assertSee('id="about-manual"', false)->assertSee($link, false);
    }

    public function test_the_version_is_the_date_and_the_short_id_of_the_last_commit(): void
    {
        Process::fake(['*' => Process::result("2026-12-13\n")]);
        $this->assertSame('2026-12-13 (01234567)', $this->labelOf(self::COMMIT));
        Process::assertRan(fn ($process) => end($process->command) === self::COMMIT);
    }

    public function test_without_an_answer_from_git_the_id_alone(): void
    {
        Process::fake(['*' => Process::result('', 'fatal: bad object', 128)]);
        $this->assertSame('01234567', $this->labelOf(self::COMMIT));
    }

    public function test_with_git_missing_or_too_slow_the_id_alone(): void
    {
        Process::fake(fn () => throw new RuntimeException('no git'));
        $this->assertSame('01234567', $this->labelOf(self::COMMIT));
    }

    public function test_a_folder_without_git_history_has_no_version(): void
    {
        Process::fake();
        $this->assertNull($this->labelOf(null));
        Process::assertNothingRan();
    }

    public function test_only_signed_in_users_are_told_the_version(): void
    {
        Process::fake(['*' => Process::result("2026-12-13\n")]);
        $this->get('/about')->assertOk()->assertDontSee('about-version', false);
        Process::assertNothingRan();

        $label = AppVersion::label();
        $page = $this->actingAs(User::factory()->reader()->create())->get('/about')->assertOk();
        $label === null   // the tests' folder has no readable .git (a worktree inside a container)
            ? $page->assertDontSee('about-version', false)
            : $page->assertSee('id="about-version"', false)->assertSeeInOrder(['Έκδοση:', $label]);
    }
}
