<?php

namespace App\Services\Backups;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Z38 (owner, 2026-12-10, question 20): a write-only PSR-7 stream over a SealWriter, so a zip made by ZipStream is
 * encrypted as it is written, straight to the backup disk: nothing unencrypted on the server, no room needed there.
 * Also counts what went in and keeps its last bytes (the zip's end records) for the check after it.
 */
final class SealWriterStream implements StreamInterface
{
    /** the zip's end records: the end of central directory (22 bytes + a comment up to 64 KB) and the Zip64 locator */
    public const TAIL = 66000;

    private int $size = 0;

    private string $tail = '';

    public function __construct(private SealWriter $writer) {}

    public function write(string $string): int
    {
        $this->writer->write($string);
        $this->size += strlen($string);
        $this->tail = substr($this->tail.$string, -self::TAIL);

        return strlen($string);
    }

    public function written(): int
    {
        return $this->size;
    }

    public function tail(): string
    {
        return $this->tail;
    }

    public function isWritable(): bool
    {
        return true;
    }

    public function isReadable(): bool
    {
        return false;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function tell(): int
    {
        return $this->size;
    }

    public function eof(): bool
    {
        return false;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function getMetadata(?string $key = null)
    {
        return $key === null ? [] : null;
    }

    public function __toString(): string
    {
        return '';
    }

    public function close(): void {}

    public function detach()
    {
        return null;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('Not seekable.');
    }

    public function rewind(): void
    {
        throw new RuntimeException('Not seekable.');
    }

    public function read(int $length): string
    {
        throw new RuntimeException('Write only.');
    }

    public function getContents(): string
    {
        throw new RuntimeException('Write only.');
    }
}
