<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\User;
use App\Support\Branding;
use App\Support\Navigation;
use App\Support\SettingsCatalog;

/**
 * W01 (owner, 2026-12-01): the first page is the sign-in page (no extra click on «Είσοδος»): the banner right above the
 * form, room at the bottom for «Πληροφορίες» and the manual; the institution's logo top left on every page, optional
 * (Ρυθμίσεις → `showLogo`, on by default).
 */
class WelcomePageTest extends FeatureTestCase
{
    public function test_the_first_page_is_the_sign_in_form_under_the_banner(): void
    {
        foreach (['/', '/login'] as $url) {
            $page = $this->get($url)->assertOk();
            $page->assertSee('id="welcome-banner"', false)->assertSee('banner-1200.webp', false)
                ->assertSee('id="login-form"', false)->assertSee('action="'.url('/login').'"', false)
                ->assertSee('name="username"', false)->assertSee('name="password"', false)->assertSee('name="remember"', false)
                ->assertSee('id="welcome-extras"', false)->assertSee('Πληροφορίες')->assertSee('Εγχειρίδιο χρήσης')
                ->assertSee('background.webp', false)
                ->assertDontSee('app-topbar', false)->assertDontSee('books.jpg', false);
            $this->assertLessThan(
                strpos($page->getContent(), 'id="login-form"'), strpos($page->getContent(), 'id="welcome-banner"'),
                'the banner is above the form'
            );
        }
    }

    /** TH01 (owner, 2026-12-05): the application is «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ»; its ship is a watermark on the first page */
    public function test_the_application_is_named_theseus_and_its_ship_is_on_the_first_page(): void
    {
        $this->assertStringContainsString('ΘΗΣΕΑΣ', (string) config('app.name'));
        $this->get('/')->assertOk()->assertSee('id="welcome-ship"', false)->assertSee('ΘΗΣΕΑΣ');
        $this->get('/about')->assertOk()->assertSee('Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ')->assertSee('id="about-ship"', false);
        $this->get('/about')->assertSee('href="https://github.com/thagorastos"', false)->assertSee('href="https://github.com/dipelaserasmus-del"', false);
        $this->get('/')->assertDontSee('welcome-credit', false);   // the old «GΘ © Laravel» line is gone
        $this->assertFileExists(resource_path('modern/img/theseus-ship.svg'));
        $this->assertLessThan(12 * 1024, filesize(resource_path('modern/img/theseus-ship.svg')), 'the drawing stays small');
    }

    public function test_signing_in_from_the_first_page(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('secret-pass')]);
        $this->from('/')->post('/login', ['username' => $user->username, 'password' => 'λάθος'])->assertRedirect('/');
        $this->followingRedirects()->from('/')->post('/login', ['username' => $user->username, 'password' => 'λάθος'])
            ->assertSee('id="welcome-banner"', false)->assertSee('is-invalid', false);

        $this->post('/login', ['username' => $user->username, 'password' => 'secret-pass']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_signed_in_user_goes_on_to_the_app(): void
    {
        $user = User::factory()->writer()->create();
        $this->actingAs($user)->get('/')->assertRedirect(Navigation::landing($user));
    }

    public function test_the_logo_is_on_by_default_top_left_on_every_page(): void
    {
        $this->assertTrue(Branding::showLogo(), 'never stored = on');
        $this->assertSame('1', SettingsCatalog::values()['showLogo'], 'the settings page shows it on');

        $this->get('/password/resetForm')->assertSee('brand-logo', false);   // the other sign-in pages too
        $user = User::factory()->writer()->create();
        $page = $this->actingAs($user)->get('/about')->assertOk();
        $page->assertSee('class="brand-logo me-2"', false)->assertSee('logo-48.webp', false)->assertSee('logo-96.webp', false);
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'brand-institution'), strpos($html, 'brand-logo'), 'the logo comes before the name');
    }

    public function test_without_the_logo_the_application_name_instead_of_the_banner(): void
    {
        Config::setConfigValueOf(Branding::SETTING, '0');
        $this->assertFalse(Branding::showLogo());

        $this->get('/')->assertOk()->assertDontSee('id="welcome-banner"', false)->assertSee('id="welcome-title"', false)
            ->assertSee('id="login-form"', false);
        $user = User::factory()->writer()->create();
        $this->actingAs($user)->get('/about')->assertDontSee('brand-logo', false);
    }

    /** W02 (owner, 2026-12-01): «Πληροφορίες» on the first page opens the about page, for every visitor */
    public function test_the_about_page_is_open_to_every_visitor(): void
    {
        $this->get('/')->assertSee('id="welcome-about" href="'.url('/about').'"', false);
        $page = $this->get('/about')->assertOk();
        $page->assertSee('Γεώργιος Θεοδώρου')->assertSee('Παναγιώτης Ζώτος')   // the original developers stay named
            ->assertSee('href="'.url('/').'" id="about-back"', false)->assertDontSee('id="nav-user"', false);

        $user = User::factory()->reader()->create();
        $this->actingAs($user)->get('/about')->assertOk()->assertSee('id="nav-user"', false)->assertDontSee('id="about-back"', false);
    }

    public function test_the_pictures_are_small(): void
    {
        foreach (['logo-48.webp' => 8, 'logo-96.webp' => 16, 'logo-144.webp' => 24, 'banner-640.webp' => 20,
            'banner-1200.webp' => 40, 'banner-2000.webp' => 80, 'background.webp' => 10] as $file => $kb) {
            $path = public_path(Branding::DIR.'/'.$file);
            $this->assertFileExists($path);
            $this->assertLessThan($kb * 1024, filesize($path), "$file stays under $kb KB");
        }
    }
}
