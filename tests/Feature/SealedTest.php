<?php

namespace Tests\Feature;

use App\Services\Backups\BackupKey;
use App\Services\Backups\Sealed;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * R6u: the encrypted file of the full backups (Sealed, SealWriter, SealedStream) and its key (BackupKey): what goes in
 * comes out, and anything else (a changed byte, a file cut short or with something added, another key) is refused,
 * never read as a different content.
 */
class SealedTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing-sealed-'.bin2hex(random_bytes(3)));
        File::ensureDirectoryExists($this->dir);
        config(['backups.key' => BackupKey::generate(), 'backups.old_keys' => '']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_the_content_comes_back_whole_at_every_size_around_a_chunk(): void
    {
        $key = BackupKey::current();
        foreach ([0, 1, Sealed::CHUNK - 1, Sealed::CHUNK, Sealed::CHUNK + 1, 2 * Sealed::CHUNK, 2 * Sealed::CHUNK + 5] as $size) {
            $content = $size === 0 ? "" : random_bytes($size);
            file_put_contents($this->dir.'/plain', $content);
            $result = Sealed::sealFile($this->dir.'/plain', $this->dir.'/sealed', $key);

            $this->assertSame(['sha256' => hash('sha256', $content), 'size' => $size], $result, "size $size");
            $this->assertSame(Sealed::sealedSize($size), filesize($this->dir.'/sealed'));
            $this->assertSame($size, Sealed::plainSize(filesize($this->dir.'/sealed')));
            $this->assertSame($content, Sealed::contents($this->dir.'/sealed'));
            $this->assertSame(hash('sha256', $content), Sealed::hashFile($this->dir.'/sealed'));
            $this->assertSame($size, filesize(Sealed::readable($this->dir.'/sealed')), 'the stream reports the content\'s size');
            $this->assertSame($key->fingerprint, Sealed::fingerprint($this->dir.'/sealed'));
            if ($size >= 16) {
                $this->assertStringNotContainsString(substr($content, 0, 16), file_get_contents($this->dir.'/sealed'));
            }
        }
        $this->assertSame([], glob($this->dir.'/.seal-*'), 'no temporary file left');
    }

    public function test_a_changed_byte_a_cut_file_or_added_bytes_are_refused(): void
    {
        $content = random_bytes(2 * Sealed::CHUNK + 100);
        Sealed::sealString($content, $this->dir.'/good', BackupKey::current());
        $good = file_get_contents($this->dir.'/good');
        $variants = [
            'a changed byte' => substr_replace($good, chr(ord($good[Sealed::HEADER + 10]) ^ 1), Sealed::HEADER + 10, 1),
            'cut after a whole chunk' => substr($good, 0, Sealed::HEADER + 2 * (Sealed::CHUNK + Sealed::OVERHEAD)),
            'cut in a chunk' => substr($good, 0, -50),
            'the header only' => substr($good, 0, Sealed::HEADER),
            'bytes added' => $good.'x',
            'another file\'s first chunk' => null,
        ];
        Sealed::sealString(random_bytes(2 * Sealed::CHUNK + 100), $this->dir.'/other', BackupKey::current());
        $variants['another file\'s first chunk'] = substr(file_get_contents($this->dir.'/other'), 0, Sealed::HEADER + Sealed::CHUNK + Sealed::OVERHEAD)
            .substr($good, Sealed::HEADER + Sealed::CHUNK + Sealed::OVERHEAD);
        foreach ($variants as $what => $bytes) {
            file_put_contents($this->dir.'/bad', $bytes);
            $this->assertNull(Sealed::hashFile($this->dir.'/bad'), $what);
            try {
                Sealed::contents($this->dir.'/bad');
                $this->fail("$what was read");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_another_key_cannot_read_it_and_an_old_key_still_can(): void
    {
        $first = (string) config('backups.key');
        Sealed::sealString('the protocols', $this->dir.'/sealed', BackupKey::current());
        $fingerprint = BackupKey::current()->fingerprint;

        config(['backups.key' => BackupKey::generate()]);
        $this->assertNull(Sealed::hashFile($this->dir.'/sealed'));
        try {
            Sealed::contents($this->dir.'/sealed');
            $this->fail('read with another key');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(BackupKey::display($fingerprint), $e->getMessage(), 'the message names the key it needs');
        }

        config(['backups.old_keys' => ' '.BackupKey::generate().', '.$first]);
        $this->assertSame('the protocols', Sealed::contents($this->dir.'/sealed'), 'BACKUP_OLD_KEYS keeps it readable');
    }

    public function test_the_key_is_44_characters_and_anything_else_is_refused(): void
    {
        $text = BackupKey::generate();
        $this->assertSame(44, strlen($text));
        $this->assertSame(BackupKey::fromString($text)->fingerprint, BackupKey::fromString(" $text\n")->fingerprint);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', BackupKey::fromString($text)->fingerprint);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/', BackupKey::display(BackupKey::fromString($text)->fingerprint));
        foreach (['', 'short', base64_encode(random_bytes(31)), substr($text, 0, 43).'!'] as $bad) {
            $this->assertNull(BackupKey::fromString($bad), $bad);
        }
        config(['backups.key' => 'not a key']);
        $this->assertNull(BackupKey::current());
        $this->assertStringContainsString('δεν είναι έγκυρο', BackupKey::problem());
        config(['backups.key' => '']);
        $this->assertStringContainsString('./ops.sh backup-key', BackupKey::problem());
        $this->assertStringNotContainsString($text, print_r(BackupKey::fromString($text), true), 'never printed in a dump');
    }

    public function test_a_file_that_is_not_encrypted_is_read_as_it_is(): void
    {
        file_put_contents($this->dir.'/plain', 'plain text');
        $this->assertFalse(Sealed::isSealed($this->dir.'/plain'));
        $this->assertSame($this->dir.'/plain', Sealed::readable($this->dir.'/plain'));
        $this->assertSame(hash('sha256', 'plain text'), Sealed::hashFile($this->dir.'/plain'));
        $this->assertNull(Sealed::hashFile($this->dir.'/missing'));
    }
}
