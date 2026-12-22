<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Support\Season;
use App\Support\UserPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeMailbox;

/**
 * HD01 (owner, 2026-12-02): in the holiday periods the inbox's envelopes get a small seasonal touch (season-<name>);
 * each user turns it off from the inbox's ⚙ until the next period; an administrator turns it off for everyone
 * (inboxSeasonal, on unless set). Dates are fixed here, so the tests pass on any day.
 */
class SeasonalEnvelopesTest extends FeatureTestCase
{
    /** an e-mail's envelope (not the ⚙ menu, which is part of the same page) with a season */
    private const DECORATED = '~class="inbox-(no)?envelope[^"]*season-~';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 2);
        $mailbox = FakeMailbox::install($this->app);
        config(['imap.deferred_inbox' => false]);
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 2) as $i => $file) {
            $mailbox->messages[$i + 1] = file_get_contents($file);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, Season::TIMEZONE));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($moment, Season::TIMEZONE));
    }

    /** @return array<string, array{string, ?string}> */
    public static function days(): array
    {
        return [
            'the day before Christmas starts' => ['2026-11-30', null],
            'Christmas, first day' => ['2026-12-01', 'christmas-2026'],
            'Christmas, in the new year' => ['2027-01-10', 'christmas-2026'],
            'Christmas, last day' => ['2027-01-15', 'christmas-2026'],
            'the day after Christmas' => ['2027-01-16', null],
            'Easter 2027 −16 days' => ['2027-04-16', null],
            'Easter 2027 −15 days' => ['2027-04-17', 'easter-2027'],
            'Easter Sunday 2027' => ['2027-05-02', 'easter-2027'],
            'Easter Monday 2027' => ['2027-05-03', 'easter-2027'],
            'Easter 2027 +2 days' => ['2027-05-04', null],
            'Easter 2026 −15 days' => ['2026-03-28', 'easter-2026'],
            'Easter Monday 2026' => ['2026-04-13', 'easter-2026'],
            'the day before summer' => ['2027-05-31', null],
            'summer, first day' => ['2027-06-01', 'summer-2027'],
            'summer, last day' => ['2027-08-30', 'summer-2027'],
            'the day after summer' => ['2027-08-31', null],
            'autumn' => ['2027-10-15', null],
        ];
    }

    #[DataProvider('days')]
    public function test_the_holiday_periods_include_their_first_and_last_day(string $day, ?string $id): void
    {
        $this->assertSame($id, Season::at(CarbonImmutable::parse($day.' 12:00', Season::TIMEZONE))['id'] ?? null);
    }

    public function test_orthodox_easter_dates(): void
    {
        $known = [2024 => '2024-05-05', 2025 => '2025-04-20', 2026 => '2026-04-12', 2027 => '2027-05-02',
            2028 => '2028-04-16', 2029 => '2029-04-08', 2030 => '2030-04-28', 2031 => '2031-04-13'];
        foreach ($known as $year => $date) {
            $this->assertSame($date, Season::orthodoxEaster($year)->toDateString(), (string) $year);
        }
    }

    public function test_the_day_is_counted_in_greek_time(): void
    {
        $this->assertNull(Season::at(CarbonImmutable::parse('2026-11-30 21:30', 'UTC')), '23:30 in Athens: still November');
        $this->assertSame('christmas-2026', Season::at(CarbonImmutable::parse('2026-11-30 22:30', 'UTC'))['id'], '00:30 in Athens');
    }

    public function test_the_envelopes_get_the_season_and_none_stays_a_line(): void
    {
        $user = $this->writer();
        $look = fn () => Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        foreach (['2026-12-20' => 'christmas', '2027-04-25' => 'easter', '2027-07-15' => 'summer'] as $day => $season) {
            $this->at("$day 10:00");
            foreach (['airmail', 'paper', 'plain'] as $envelope) {
                $user->forceFill(['preferences' => ['envelope' => $envelope]])->save();
                $this->assertSame(2, substr_count($look(), "class=\"inbox-envelope inbox-envelope-$envelope season-$season\""), "$day $envelope");
            }
            $user->forceFill(['preferences' => ['envelope' => 'none']])->save();
            $html = $look();
            $this->assertSame(2, substr_count($html, 'class="inbox-noenvelope"'), '«Καμία» never changes');
            $this->assertDoesNotMatchRegularExpression(self::DECORATED, $html);
        }
        $this->at('2027-10-15 10:00');
        $user->forceFill(['preferences' => ['envelope' => 'airmail']])->save();
        $html = $look();
        $this->assertSame(2, substr_count($html, 'class="inbox-envelope inbox-envelope-airmail"'), 'outside the periods: as always');
        $this->assertDoesNotMatchRegularExpression(self::DECORATED, $html);
    }

    public function test_off_lasts_until_the_next_holiday_period(): void
    {
        $user = $this->writer();
        $this->at('2026-12-20 10:00');
        $this->assertSame('christmas', UserPreferences::season($user));
        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertOk()->assertJson(['value' => 'off']);
        $this->assertSame('christmas-2026', $user->fresh()->preferences['seasonOff']);
        $this->assertNull(UserPreferences::season($user->fresh()));
        $this->assertDoesNotMatchRegularExpression(self::DECORATED, Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html());
        $this->assertSame('christmas', UserPreferences::season($this->writer()), 'another user keeps it');

        $this->at('2027-01-10 10:00');
        $this->assertNull(UserPreferences::season($user->fresh()), 'still off after the new year: the same period');
        $this->at('2027-04-25 10:00');
        $this->assertSame('easter', UserPreferences::season($user->fresh()), 'the next period: on again by itself');

        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertOk();
        $this->assertNull(UserPreferences::season($user->fresh()));
        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'on'])->assertOk()->assertJson(['value' => 'on']);
        $this->assertArrayNotHasKey('seasonOff', $user->fresh()->preferences);
        $this->assertSame('easter', UserPreferences::season($user->fresh()), 'on again at once');
    }

    public function test_only_on_or_off_and_only_in_a_period(): void
    {
        $user = $this->writer();
        $this->at('2026-12-20 10:00');
        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'maybe'])->assertStatus(422);
        $this->actingAs($user)->postJson('/preferences', ['key' => 'seasonOff', 'value' => 'christmas-2099'])->assertStatus(422);
        $this->at('2027-10-15 10:00');
        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertStatus(422);
        $this->assertArrayNotHasKey('seasonOff', $user->fresh()->preferences ?? []);
    }

    public function test_the_switch_is_under_the_gear_only_in_a_period(): void
    {
        $user = $this->writer();
        $this->at('2026-12-20 10:00');
        $menu = substr($this->actingAs($user)->get('/inbox')->assertOk()->getContent(), 0);
        $menu = substr($menu, strpos($menu, 'id="page-prefs"'));
        $this->assertStringContainsString('Χριστουγεννιάτικος στολισμός', $menu);
        $this->assertMatchesRegularExpression('~data-preference="season" data-value="on"[^>]*aria-pressed="true"~', $menu);
        $this->assertMatchesRegularExpression('~data-preference="season" data-value="off"[^>]*aria-pressed="false"~', $menu);

        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertOk();
        $menu = $this->actingAs($user->fresh())->get('/inbox')->getContent();
        $this->assertMatchesRegularExpression('~data-preference="season" data-value="off"[^>]*aria-pressed="true"~', $menu);

        $this->at('2027-07-15 10:00');
        $this->assertStringContainsString('Καλοκαιρινός στολισμός', $this->actingAs($user->fresh())->get('/inbox')->getContent());
        $this->at('2027-10-15 10:00');
        $this->assertStringNotContainsString('data-preference="season"', $this->actingAs($user->fresh())->get('/inbox')->getContent());
    }

    public function test_an_administrator_turns_it_off_for_everyone(): void
    {
        $user = $this->writer();
        $this->at('2026-12-20 10:00');
        $this->assertSame('christmas', UserPreferences::season($user), 'never set: on');
        $this->setting('inboxSeasonal', '0');
        $this->assertNull(UserPreferences::season($user));
        $html = $this->actingAs($user)->get('/inbox')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression(self::DECORATED, $html);
        $this->assertStringNotContainsString('data-preference="season"', $html, 'no switch either');
        $this->actingAs($user)->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertStatus(422);
        $this->setting('inboxSeasonal', '1');
        $this->assertSame('christmas', UserPreferences::season($user));
    }

    /** HD02 (owner, 2026-12-22): a line on the inbox's list and pane (the forms have their envelope), and on the list of protocols; one switch for all */
    public function test_the_other_panes_and_the_list_of_protocols_get_a_line(): void
    {
        $user = $this->writer();
        $user->forceFill(['preferences' => ['envelope' => 'airmail', 'inboxMail' => 'beside']])->save();
        $inbox = fn () => Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        $list = fn () => $this->actingAs($user->fresh())->get('/home/list')->assertOk()->getContent();
        foreach (['2026-12-20' => 'christmas', '2027-04-25' => 'easter', '2027-07-15' => 'summer'] as $day => $season) {
            $this->at("$day 10:00");
            $html = $inbox();
            foreach (['inbox-sidebar list-group shadow-sm' => 1, 'inbox-pane-head' => 2] as $part => $times) {
                $this->assertSame($times, substr_count($html, "$part season-line-$season\""), "$day $part");
            }
            $html = $list();
            $this->assertStringContainsString("class=\"list-head season-line-$season\"", $html);
            $this->assertMatchesRegularExpression("~<h1[^>]*id=\"list-title\">[^<]+<span class=\"season-pic season-pic-$season ms-2\" aria-hidden=\"true\"></span></h1>~", $html);
            $this->assertStringContainsString('data-preference="season"', $html, 'the switch under the list\'s ⚙ too');
        }
        $user->forceFill(['preferences' => ['envelope' => 'none', 'inboxMail' => 'beside']])->save();
        $this->assertStringNotContainsString('season-line-', $inbox(), '«Καμία»: nothing in the inbox');
        $this->assertStringContainsString('season-line-summer', $list());

        $user->forceFill(['preferences' => ['envelope' => 'airmail', 'inboxMail' => 'beside']])->save();
        $this->actingAs($user->fresh())->postJson('/preferences', ['key' => 'season', 'value' => 'off'])->assertOk();
        $this->assertStringNotContainsString('season-line-', $inbox().$list(), 'off for the user');
        $this->actingAs($user->fresh())->postJson('/preferences', ['key' => 'season', 'value' => 'on'])->assertOk();
        $this->setting('inboxSeasonal', '0');
        $this->assertStringNotContainsString('season-', $list(), 'off for everyone: no switch either');
        $this->assertStringNotContainsString('season-line-', $inbox());
        $this->setting('inboxSeasonal', '1');
        $this->at('2027-10-15 10:00');
        $this->assertStringNotContainsString('season-', $list(), 'outside the periods');
    }

    public function test_the_setting_is_on_the_inbox_section_of_the_settings(): void
    {
        $this->setting('inboxSeasonal', null);
        $this->actingAs($this->admin())->get('/settings?section=inbox')->assertOk()
            ->assertSee('Εποχικός στολισμός στα Εισερχόμενα και στη λίστα πρωτοκόλλων');
    }
}
