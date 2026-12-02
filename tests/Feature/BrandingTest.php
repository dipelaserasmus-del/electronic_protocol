<?php

namespace Tests\Feature;

use App\Livewire\BrandingPage;
use App\Models\AuditEntry;
use App\Models\Config;
use App\Services\Branding\BrandImages;
use App\Support\Branding;
use App\Support\Navigation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * W03 (owner, 2026-12-01): administrators upload their own logo and banner (Διαχείριση → Λογότυπο και banner); the
 * page says what pictures are needed; the application makes the small WebP files and serves them to every visitor.
 */
class BrandingTest extends FeatureTestCase
{
    /** an invented picture: a disc on a light background (or transparent), $w × $h */
    private function picture(int $w, int $h, string $type = 'png', bool $transparent = false): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, $transparent ? imagecolorallocatealpha($img, 0, 0, 0, 127) : imagecolorallocate($img, 240, 230, 210));
        imagealphablending($img, true);
        imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), intdiv(min($w, $h), 2), intdiv(min($w, $h), 2), imagecolorallocate($img, 30, 80, 140));
        ob_start();
        $type === 'jpg' ? imagejpeg($img) : imagepng($img);

        return UploadedFile::fake()->createWithContent("εικόνα.$type", (string) ob_get_clean());
    }

    /** R6n (owner, 2026-12-02): a section of Ρυθμίσεις (after Υπηρεσία/Οργανισμός), no longer in the user menu */
    public function test_only_administrators_open_the_page_in_the_settings(): void
    {
        $this->actingAs($this->writer())->get('/settings?section=branding')->assertRedirect('/home');
        Livewire::actingAs($this->writer())->test(BrandingPage::class)->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/branding')->assertRedirect('/settings?section=branding');
        $this->actingAs($admin)->get('/settings?section=branding')->assertOk()
            ->assertSee('Τι εικόνα χρειάζεται')->assertSee('512 × 512')->assertSee('2000 × 400')->assertSee('5 MB')
            ->assertSee('PNG, JPG ή WEBP')->assertDontSee('id="settings-save"', false);   // no settings of its own
        foreach ([$admin, $this->writer()] as $user) {
            $this->assertNotContains('Λογότυπο και banner', array_merge(...array_map(fn ($g) => array_column($g, 'label'), array_values(Navigation::manage($user)))));
        }
    }

    public function test_an_uploaded_logo_is_made_into_small_webp_files_served_to_everyone(): void
    {
        $this->assertStringContainsString('/images/brand/logo-48.webp', Branding::asset('logo-48.webp'), 'the application\'s own before');
        $page = Livewire::actingAs($this->admin())->test(BrandingPage::class)
            ->set('logoUpload', $this->picture(800, 600, 'png', true))->assertHasNoErrors();
        $this->assertStringContainsString('id="branding-logo-new"', $page->html(), 'a preview before saving');
        $this->assertStringContainsString('data:image/webp;base64,', $page->html());
        $this->assertNull(Branding::own('logo'), 'nothing changes before «Αποθήκευση»');

        $page->call('save', 'logo')->assertHasNoErrors();
        foreach (BrandImages::FILES['logo'] as $file => $size) {
            $bytes = Storage::get('brand/'.$file);
            $this->assertNotNull($bytes, $file);
            $info = getimagesizefromstring($bytes);
            $this->assertSame([$size, $size, IMAGETYPE_WEBP], [$info[0], $info[1], $info[2]], "$file: square WebP");
            $this->assertLessThan(30 * 1024, strlen($bytes));
        }
        $own = Branding::own('logo');
        $this->assertNotNull($own);
        $this->assertSame(url('/brand/logo-48.webp').'?v='.$own['v'], Branding::asset('logo-48.webp'));
        $this->assertStringContainsString('/images/brand/banner-1200.webp', Branding::asset('banner-1200.webp'), 'the banner is still the application\'s');

        // every page, and every visitor: the first page is the sign-in page
        auth()->logout();
        $this->get('/password/resetForm')->assertSee(url('/brand/logo-96.webp').'?v='.$own['v'], false);
        $file = $this->get('/brand/logo-144.webp?v='.$own['v'])->assertOk();
        $this->assertSame('image/webp', $file->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', $file->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $file->headers->get('X-Content-Type-Options'));
        $this->get('/brand/banner-640.webp')->assertNotFound();   // not uploaded
        $this->get('/brand/other.webp')->assertNotFound();        // only the known names
        $this->get('/brand/..%2F.env')->assertNotFound();

        // who changed it: the audit log
        $this->assertTrue(AuditEntry::where('entity_type', 'setting')->get()->contains(fn ($e) => ($e->context['key'] ?? '') === 'brandLogo'));
    }

    public function test_an_uploaded_banner_sets_the_first_pages_size_and_paper(): void
    {
        Livewire::actingAs($this->admin())->test(BrandingPage::class)
            ->set('bannerUpload', $this->picture(1500, 375, 'jpg'))->assertHasNoErrors()   // 4:1
            ->call('save', 'banner')->assertHasNoErrors();
        foreach (['banner-640.webp' => [640, 160], 'banner-1200.webp' => [1200, 300], 'banner-2000.webp' => [2000, 500], 'background.webp' => [1000, 600]] as $file => $size) {
            $info = getimagesizefromstring((string) Storage::get('brand/'.$file));
            $this->assertSame($size, [$info[0], $info[1]], $file);
        }
        $own = Branding::own('banner');
        $this->assertMatchesRegularExpression('~^#f[01]e[56]d[12]$~', $own['paper'], 'the colour of its edges (240, 230, 210; JPEG ±1)');
        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSee('width="2000" height="500"', false)
            ->assertSee(url('/brand/banner-2000.webp').'?v='.$own['v'].' 2000w', false)
            ->assertSee(url('/brand/background.webp').'?v='.$own['v'], false)
            ->assertSee('background-color: '.$own['paper'], false);
    }

    public function test_wrong_pictures_are_refused_with_the_reason(): void
    {
        $page = Livewire::actingAs($this->admin())->test(BrandingPage::class);
        $page->set('logoUpload', $this->picture(100, 100))->assertHasErrors('logoUpload');
        $this->assertStringContainsString('τουλάχιστον 144 × 144', $page->html());
        $this->assertNull($page->get('logoUpload'), 'dropped');

        $page->set('bannerUpload', $this->picture(1200, 1200))->assertHasErrors('bannerUpload');
        $this->assertStringContainsString('οριζόντια λωρίδα', $page->html());
        $page->set('bannerUpload', $this->picture(1000, 200))->assertHasErrors('bannerUpload');
        $this->assertStringContainsString('πλάτος τουλάχιστον 1200', $page->html());

        $page->set('logoUpload', UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"/>'))->assertHasErrors('logoUpload');
        $this->assertStringContainsString('δεν είναι εικόνα PNG, JPG ή WEBP', $page->html());
        // review of W03: a damaged picture whose header is intact (a 512 × 512 PNG cut after 33 bytes)
        $png = (string) $this->picture(512, 512)->get();
        $page->set('logoUpload', UploadedFile::fake()->createWithContent('logo.png', substr($png, 0, 33)))->assertHasErrors('logoUpload');
        $this->assertStringContainsString('Η εικόνα δεν διαβάζεται', $page->html());
        $this->assertNull($page->get('logoUpload'));
        $page->set('logoUpload', UploadedFile::fake()->create('logo.png', 6000, 'image/png'))->assertHasErrors('logoUpload');
        $this->assertStringContainsString('μεγαλύτερο από 5 MB', $page->html());

        // a good picture after a refused one: the field is no longer marked wrong
        $page->set('bannerUpload', $this->picture(2000, 400))->assertHasNoErrors('bannerUpload');
        $this->assertStringNotContainsString('id="branding-banner-error"', $page->html());
        $this->assertDoesNotMatchRegularExpression('~is-invalid[^>]*id="branding-banner-file"~', $page->html());
        $page->call('cancel', 'banner');

        $page->call('save', 'logo');
        $this->assertNull(Branding::own('logo'));
        $this->assertSame([], Storage::allFiles('brand'));
    }

    public function test_restore_brings_back_the_applications_pictures(): void
    {
        $page = Livewire::actingAs($this->admin())->test(BrandingPage::class)
            ->set('logoUpload', $this->picture(512, 512))->call('save', 'logo')
            ->set('bannerUpload', $this->picture(2000, 400))->call('save', 'banner');
        $this->assertCount(7, Storage::allFiles('brand'));

        // the database without the files (restored on another server): the application's own, not broken pictures
        Storage::delete('brand/logo-48.webp');
        \Illuminate\Support\Once::flush();
        $this->assertNull(Branding::own('logo'));
        $this->assertStringContainsString('/images/brand/logo-48.webp', Branding::asset('logo-48.webp'));
        Storage::put('brand/logo-48.webp', 'x');
        \Illuminate\Support\Once::flush();
        $this->assertNotNull(Branding::own('logo'));

        $page->call('restore', 'logo');
        $this->assertNull(Branding::own('logo'));
        $this->assertNotNull(Branding::own('banner'), 'the other one stays');
        $this->assertStringContainsString('/images/brand/logo-48.webp', Branding::asset('logo-48.webp'));
        $this->assertCount(4, Storage::allFiles('brand'));
        $page->call('restore', 'banner');
        $this->assertSame([], Storage::allFiles('brand'));
        auth()->logout();
        $this->get('/')->assertSee('width="2000" height="400"', false)->assertSee('/images/brand/banner-2000.webp', false);
    }

    public function test_a_writer_cannot_call_the_page(): void
    {
        $this->assertFalse(BrandingPage::allowed($this->writer()));
        $this->assertTrue(BrandingPage::allowed($this->admin()));
        $this->assertSame('', (string) Config::getConfigValueOf('brandLogo'));
    }
}
