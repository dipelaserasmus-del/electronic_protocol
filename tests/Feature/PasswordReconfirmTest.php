<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Services\Auth\PasswordReconfirm;
use App\Services\Backups\FullRestores;
use Livewire\Livewire;

/**
 * Z35 (P12, penetration test): the restore form (*Επαναφορά*) checked the administrator's password with no limit:
 * 25 wrong guesses in a few seconds, all answered «Λάθος κωδικός.», and the right one then answered with the date
 * prompt. Whoever held the session could find the password. Now 5 wrong a minute, 20 in 15 minutes for every
 * re-check of the password together (also the detaching of a year, YearDetach).
 */
class PasswordReconfirmTest extends FeatureTestCase
{
    private const RIGHT = 'σωστός-κωδικός';

    private function backup(): FullBackup
    {
        return FullBackup::create(['kind' => 'manual', 'status' => FullBackup::OK, 'requested_at' => now(), 'finished_at' => now()]);
    }

    public function test_the_restore_s_password_is_limited_and_the_right_one_waits_too(): void
    {
        $admin = \App\Models\User::factory()->admin()->create(['password' => bcrypt(self::RIGHT)]);
        $restores = app(FullRestores::class);
        $b = $this->backup();
        foreach (range(1, 5) as $i) {
            $this->assertSame('Λάθος κωδικός.', $restores->request($b, $admin, "Wrong-guess-$i", '01/01/1999'));
        }
        $refused = $restores->request($b, $admin, self::RIGHT, '01/01/1999');
        $this->assertStringStartsWith('Πολλές λανθασμένες προσπάθειες κωδικού: δοκιμάστε σε ', (string) $refused,
            'the right password does not tell itself apart while the limit holds');
        $this->assertSame(0, FullRestore::count());

        $this->travel(61)->seconds();
        $this->assertStringContainsString('Γράψτε την ημερομηνία', (string) $restores->request($b, $admin, self::RIGHT, '01/01/1999'),
            'a minute later the right password goes on to the date');
        $this->assertSame('Λάθος κωδικός.', $restores->request($b, $admin, 'Wrong-again', '01/01/1999'), 'the minute starts again after a right one');
    }

    public function test_twenty_wrong_in_fifteen_minutes_for_every_re_check_together(): void
    {
        $admin = \App\Models\User::factory()->admin()->create(['password' => bcrypt(self::RIGHT)]);
        foreach (range(1, 4) as $minute) {   // 5 a minute stays under the minute's limit: 20 in 4 minutes, two actions
            foreach (range(1, 5) as $i) {
                $this->assertSame('Λάθος κωδικός.', PasswordReconfirm::check($admin, "w$minute-$i", $minute % 2 ? 'restore' : 'year-detach'));
            }
            $this->travel(61)->seconds();
        }
        $this->assertStringStartsWith('Πολλές λανθασμένες προσπάθειες κωδικού', (string) PasswordReconfirm::check($admin, self::RIGHT, 'restore'));
        $this->assertStringStartsWith('Πολλές λανθασμένες προσπάθειες κωδικού', (string) PasswordReconfirm::check($admin, self::RIGHT, 'year-detach'));

        $other = \App\Models\User::factory()->admin()->create(['password' => bcrypt(self::RIGHT)]);
        $this->assertNull(PasswordReconfirm::check($other, self::RIGHT, 'restore'), 'another administrator is not held');

        $this->travel(15)->minutes();
        $this->assertNull(PasswordReconfirm::check($admin, self::RIGHT, 'restore'));
    }

    public function test_the_page_shows_the_wait_under_the_password(): void
    {
        $admin = \App\Models\User::factory()->admin()->create(['password' => bcrypt(self::RIGHT)]);
        $b = $this->backup();
        $page = Livewire::actingAs($admin)->test(BackupPage::class)->call('askRestore', $b->id);
        foreach (range(1, 5) as $i) {
            $page->set('restorePassword', "Wrong-guess-$i")->set('restoreDate', '01/01/1999')->call('requestRestore')
                ->assertHasErrors('restorePassword');
        }
        $page->set('restorePassword', self::RIGHT)->set('restoreDate', '01/01/1999')->call('requestRestore')
            ->assertHasErrors('restorePassword')->assertHasNoErrors('restoreDate');
        $this->assertStringStartsWith('Πολλές λανθασμένες προσπάθειες κωδικού', (string) last($page->errors()->get('restorePassword')));
        $this->assertSame(0, FullRestore::count());
    }
}
