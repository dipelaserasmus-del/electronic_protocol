<?php

namespace Tests\Feature;

use App\Services\Manual\ManualBuilder;
use Illuminate\Support\Facades\File;

/**
 * W04 (owner, 2026-12-10: «build the manual»): the HTML manual is committed in public/manual. It must always be what
 * `manual:build` makes from docs/manual now, so a manual change without a new build fails here (and in CI) instead of
 * reaching the office as an old page. Fix: `./dev.sh artisan manual:build` and commit public/manual.
 */
class ManualBuiltTest extends FeatureTestCase
{
    public function test_the_committed_html_manual_is_built_from_the_current_markdown(): void
    {
        $committed = public_path('manual');
        $this->assertFileExists($committed.'/'.ManualBuilder::MARKER, 'The HTML manual is not built: ./dev.sh artisan manual:build');
        $this->assertFileExists($committed.'/el/index.html', 'The Greek edition is missing from the HTML manual.');

        $fresh = sys_get_temp_dir().'/manual-built-'.bin2hex(random_bytes(4));
        try {
            app(ManualBuilder::class)->build(base_path('docs/manual'), $fresh);
            $this->assertSame(self::files($fresh), self::files($committed), 'public/manual has other files than a new build: ./dev.sh artisan manual:build');
            $stale = [];
            foreach (self::files($fresh) as $file) {
                if (md5_file($fresh.'/'.$file) !== md5_file($committed.'/'.$file)) {
                    $stale[] = $file;
                }
            }
            $this->assertSame([], $stale, 'These pages are older than docs/manual: ./dev.sh artisan manual:build and commit public/manual.');
        } finally {
            File::deleteDirectory($fresh);
        }
    }

    /** @return list<string> every file under $dir, relative, sorted (the marker included) */
    private static function files(string $dir): array
    {
        $files = array_map(fn ($f) => str_replace('\\', '/', $f->getRelativePathname()), File::allFiles($dir, true));
        sort($files);

        return $files;
    }
}
