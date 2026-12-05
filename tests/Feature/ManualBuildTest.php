<?php

namespace Tests\Feature;

use App\Services\Manual\ManualBuilder;
use App\Support\Manual;
use Illuminate\Support\Facades\File;

/**
 * W02 (owner, 2026-12-01): `manual:build` turns a Markdown folder into HTML pages. Tested on an invented little manual
 * in a temporary folder: the real one (docs/manual) is converted only when the owner says so.
 */
class ManualBuildTest extends FeatureTestCase
{
    private string $src;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $base = sys_get_temp_dir().'/manual-test-'.bin2hex(random_bytes(4));
        $this->src = $base.'/docs/manual';
        $this->out = $base.'/out';
        File::ensureDirectoryExists($this->src.'/user');
        File::ensureDirectoryExists($this->src.'/img');
        file_put_contents($this->src.'/README.md', "# Το εγχειρίδιο\n\n- [Είσοδος](user/sign-in.md)\n- [Οδηγός](../DEPLOYMENT.md#before)\n- [Site](https://example.test/x.md)\n");
        file_put_contents($this->src.'/user/index.md', "# Χρήστες\n\n[Πίσω](../README.md) · [Είσοδος](sign-in.md#for-users)\n");
        file_put_contents($this->src.'/user/sign-in.md', "# Signing in\n\n![Η σελίδα](../img/shot.png)\n\n## For users\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n<script>alert(1)</script>\n");
        file_put_contents($this->src.'/img/shot.png', 'PNG');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->src, 2));
        parent::tearDown();
    }

    public function test_every_page_becomes_html_with_its_links_and_pictures(): void
    {
        $done = app(ManualBuilder::class)->build($this->src, $this->out);
        $this->assertSame(['pages' => 3, 'files' => 1], $done);

        $index = file_get_contents($this->out.'/index.html');
        $this->assertStringContainsString('<title>Το εγχειρίδιο · Εγχειρίδιο · Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ</title>', $index);
        $this->assertStringContainsString('href="user/sign-in.html"', $index);
        $this->assertStringContainsString('href="'.ManualBuilder::REPOSITORY.'docs/DEPLOYMENT.md#before"', $index, 'outside the manual: GitHub');
        $this->assertStringContainsString('href="https://example.test/x.md"', $index, 'other sites untouched');
        $this->assertStringContainsString('href="index.html">Εγχειρίδιο χρήσης', $index);
        $this->assertStringContainsString('href="../">Η εφαρμογή', $index, 'public/manual/ → the site');

        $userIndex = file_get_contents($this->out.'/user/index.html');
        $this->assertStringContainsString('href="../index.html"', $userIndex, 'README → index.html');
        $this->assertStringContainsString('href="sign-in.html#for-users"', $userIndex);
        $this->assertStringContainsString('href="../index.html">Εγχειρίδιο χρήσης', $userIndex);
        $this->assertStringContainsString('href="../../">Η εφαρμογή', $userIndex);

        $page = file_get_contents($this->out.'/user/sign-in.html');
        $this->assertStringContainsString('src="../img/shot.png"', $page);
        $this->assertStringContainsString('id="for-users"', $page, 'GitHub-style heading ids keep the anchors working');
        $this->assertStringContainsString('<table>', $page);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page, 'raw HTML is escaped');
        $this->assertFileExists($this->out.'/img/shot.png');
        $this->assertFileExists($this->out.'/'.ManualBuilder::MARKER);
    }

    public function test_a_rebuild_replaces_its_own_folder_but_never_a_foreign_one(): void
    {
        $builder = app(ManualBuilder::class);
        $builder->build($this->src, $this->out);
        file_put_contents($this->out.'/stale.html', 'old');
        $builder->build($this->src, $this->out);
        $this->assertFileDoesNotExist($this->out.'/stale.html');

        $foreign = dirname($this->out).'/foreign';
        File::ensureDirectoryExists($foreign);
        file_put_contents($foreign.'/keep.txt', 'mine');
        $this->artisan('manual:build', ['--source' => $this->src, '--target' => $foreign])->assertFailed();
        $this->assertFileExists($foreign.'/keep.txt');
    }

    public function test_the_command_and_the_first_pages_link(): void
    {
        $this->artisan('manual:build', ['--source' => $this->src, '--target' => $this->out])
            ->expectsOutputToContain('3 pages')->assertSuccessful();
        $this->artisan('manual:build', ['--source' => dirname($this->src), '--target' => $this->out])->assertFailed();

        $this->assertSame('user/sign-in.html', ManualBuilder::htmlPath('user/sign-in.md'));
        $this->assertSame('index.html', ManualBuilder::htmlPath('README.md'));

        // the first page's link, in both states, on a temporary public folder: the real public/manual may be built
        // (and committed) or not, the test holds either way (review of #205)
        $public = dirname($this->out).'/public';
        File::ensureDirectoryExists($public);
        $realPublic = public_path();
        $this->app->usePublicPath($public);
        try {
            $this->assertFalse(Manual::isBuilt());
            $this->assertNull(Manual::url());
            $this->get('/')->assertSee('id="welcome-manual" aria-disabled="true"', false)->assertSee('σύντομα');

            $this->artisan('manual:build', ['--source' => $this->src])->assertSuccessful();   // default target: public/manual
            $this->assertFileExists($public.'/manual/index.html');
            $this->assertTrue(Manual::isBuilt());
            $this->get('/')->assertSee('id="welcome-manual" href="'.asset('manual/index.html').'"', false)->assertDontSee('σύντομα');
        } finally {
            $this->app->usePublicPath($realPublic);
        }
    }
}
