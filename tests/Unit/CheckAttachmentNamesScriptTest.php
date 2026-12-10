<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** F08: tools/check-attachment-names.php (run by the owner on the old server's files before moving them). */
class CheckAttachmentNamesScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/f08-names-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/arxeio/Φ.1', 0777, true);
        file_put_contents($this->dir.'/arxeio/Φ.1/12-20261116_Πρόσκληση.pdf', 'x');   // 25 characters, 34 bytes
        file_put_contents($this->dir.'/arxeio/Φ.1/13-20261116_a.pdf', 'x');            // 21 bytes
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->dir);
    }

    /** @return array{0: int, 1: string} exit code, output */
    private function check(string ...$args): array
    {
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, __DIR__.'/../../tools/check-attachment-names.php', ...$args])).' 2>&1', $out, $code);

        return [$code, implode("\n", $out)];
    }

    public function test_all_names_fit(): void
    {
        [$code, $out] = $this->check($this->dir);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Files checked:            2', $out);
        $this->assertStringContainsString('Names over 255 bytes:     0', $out);
        $this->assertStringContainsString('Longest name:             34 bytes', $out, 'bytes, not characters');
    }

    public function test_names_over_the_limit_are_counted_and_listed_only_on_request(): void
    {
        [$code, $out] = $this->check($this->dir, '--max-bytes=30');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Names over 30 bytes:     1', $out);
        $this->assertStringNotContainsString('Πρόσκληση', $out, 'no file names without --list');

        [, $listed] = $this->check($this->dir, '--max-bytes=30', '--list');
        $this->assertStringContainsString('arxeio/Φ.1/12-20261116_Πρόσκληση.pdf', $listed);
        $this->assertStringNotContainsString('13-20261116_a.pdf', $listed);
    }

    public function test_wrong_usage(): void
    {
        $this->assertSame(2, $this->check($this->dir.'/missing')[0]);
    }

    /**
     * Z41: what a plain copy to a Windows disk breaks is counted too: a path longer than 160 characters, and names in one
     * folder that differ only in capitals (Greek too); listed only on request.
     */
    public function test_long_paths_and_names_differing_only_in_capitals_are_counted(): void
    {
        [$code, $out] = $this->check($this->dir);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('Paths over 160 characters: 0', $out);
        $this->assertStringContainsString('Same names but capitals:  0', $out);

        file_put_contents($this->dir.'/arxeio/Φ.1/12-20261116_ΠΡΌΣΚΛΗΣΗ.pdf', 'x');
        $deep = $this->dir.'/arxeio/'.str_repeat('a', 60).'/'.str_repeat('b', 60).'/'.str_repeat('c', 30);
        mkdir($deep, 0777, true);
        file_put_contents($deep.'/1-20261116_x.pdf', 'x');   // 7 + 61 + 61 + 31 + 16 = 176 characters
        [$code, $out] = $this->check($this->dir);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Paths over 160 characters: 1', $out);
        $this->assertStringContainsString('Same names but capitals:  1', $out);
        $this->assertStringContainsString('Names over 255 bytes:     0', $out);
        $this->assertStringNotContainsString('Πρόσκληση', $out, 'no file names without --list');

        [, $listed] = $this->check($this->dir, '--list');
        $this->assertStringContainsString('arxeio/Φ.1/12-20261116_ΠΡΌΣΚΛΗΣΗ.pdf  =  arxeio/Φ.1/12-20261116_Πρόσκληση.pdf', $listed, 'sorted');
    }
}
