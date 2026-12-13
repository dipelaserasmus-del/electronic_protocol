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

    public function test_a_named_place_becomes_an_anchor_and_any_other_html_stays_text(): void
    {
        // GR01: the Greek edition keeps the English sections' ids as `<a id="…"></a>` lines
        file_put_contents($this->src.'/user/sign-in.md', "# Είσοδος\n\n<a id=\"for-users\"></a>\n## Για χρήστες\n\n"
            ."<a id=\"the-ενότητα-2\"></a>\n## Ενότητα\n\n"
            ."<a id=\"x\" onclick=\"alert(1)\"></a>\n\n<a id=\"two words\"></a>\n\n<a id=\"open\">text</a>\n");
        (new ManualBuilder())->build($this->src, $this->out);

        $page = file_get_contents($this->out.'/user/sign-in.html');
        $this->assertStringContainsString('<a id="for-users"></a>', $page);
        $this->assertStringContainsString('<a id="the-ενότητα-2"></a>', $page, 'Greek letters in an id (a GitHub id of a heading with a label)');
        $this->assertStringNotContainsString('<a id="x"', $page, 'another attribute: escaped');
        $this->assertStringContainsString('&lt;a id="x" onclick="alert(1)"&gt;', $page, 'shown as text');
        $this->assertStringNotContainsString('<a id="two words">', $page, 'not a plain name: escaped');
        $this->assertStringNotContainsString('<a id="open">', $page, 'not empty: escaped');
    }

    public function test_the_greek_edition_has_its_own_first_page_and_the_link_opens_it(): void
    {
        File::ensureDirectoryExists($this->src.'/el/user');
        file_put_contents($this->src.'/el/README.md', "# Εγχειρίδιο\n\n- [Σύνδεση](user/sign-in.md#for-users)\n- [English](../README.md)\n");
        file_put_contents($this->src.'/el/user/sign-in.md', "# Σύνδεση\n\n![Η σελίδα](../../img/shot.png)\n\n<a id=\"for-users\"></a>\n## Για χρήστες\n");
        (new ManualBuilder())->build($this->src, $this->out);

        $index = file_get_contents($this->out.'/el/index.html');
        $this->assertStringContainsString('<html lang="el">', $index);
        $this->assertStringContainsString('href="index.html">Εγχειρίδιο χρήσης', $index, 'its own first page');
        $this->assertStringContainsString('href="user/sign-in.html#for-users"', $index);
        $this->assertStringContainsString('href="../index.html"', $index, 'the English edition');
        $page = file_get_contents($this->out.'/el/user/sign-in.html');
        $this->assertStringContainsString('href="../index.html">Εγχειρίδιο χρήσης', $page);
        $this->assertStringContainsString('href="../../../"', $page, 'the application: the site\'s root');
        $this->assertStringContainsString('src="../../img/shot.png"', $page);
        $this->assertStringContainsString('<a id="for-users"></a>', $page);
        $this->assertStringContainsString('<html lang="en">', file_get_contents($this->out.'/user/sign-in.html'));

        $public = dirname($this->out).'/public';
        $realPublic = public_path();
        $this->app->usePublicPath($public);
        try {
            $this->artisan('manual:build', ['--source' => $this->src])->assertSuccessful();
            $this->assertSame(asset('manual/el/index.html'), Manual::url(), 'the first page links to the Greek edition');
            $this->get('/')->assertSee('id="welcome-manual" href="'.asset('manual/el/index.html').'"', false);
        } finally {
            $this->app->usePublicPath($realPublic);
        }
    }

    /** R3r (owner, 2026-12-13): the user menu links to the manual of the user's role; administrators to all three. */
    public function test_the_user_menu_links_to_the_manuals_of_the_users_role(): void
    {
        $public = dirname($this->out).'/public';
        File::ensureDirectoryExists($public);
        $realPublic = public_path();
        $this->app->usePublicPath($public);
        $titles = ['admin' => 'Εγχειρίδιο διαχειριστή', 'user' => 'Εγχειρίδιο χρήστη', 'sysops' => 'Εγχειρίδιο διακομιστή'];
        $expected = ['admin' => ['admin', 'user', 'sysops'], 'manager' => ['user'], 'assigner' => ['user'], 'writer' => ['user'], 'reader' => ['user']];
        $users = ['admin' => $this->admin(), 'manager' => $this->manager(), 'assigner' => $this->assigner(),
            'writer' => $this->writer(), 'reader' => $this->reader()];
        try {
            foreach ($users as $role => $user) {
                $this->assertSame([], Manual::forUser($user), "$role: not built, no link");
            }
            $this->actingAs($users['admin'])->get('/about')->assertOk()->assertDontSee('user-menu-manual', false);

            foreach (['manual', 'manual/el'] as $edition) {   // the English pages only, then the Greek ones too
                foreach (array_keys($titles) as $part) {
                    File::ensureDirectoryExists("$public/$edition/$part");
                    file_put_contents("$public/$edition/$part/index.html", 'x');
                }
                foreach ($users as $role => $user) {
                    $html = $this->actingAs($user)->get('/about')->assertOk()->getContent();
                    preg_match_all('~<a [^>]*href="([^"]+)" target="_blank" rel="noopener" id="user-menu-manual-(\w+)"><i [^>]*></i>([^<]+)</a>~u', $html, $m, PREG_SET_ORDER);
                    $this->assertSame(
                        array_map(fn ($part) => [asset("$edition/$part/index.html"), $part, $titles[$part]], $expected[$role]),
                        array_map(fn ($link) => array_slice($link, 1), $m), "$role, $edition");
                }
            }
        } finally {
            $this->app->usePublicPath($realPublic);
        }
    }
}
