<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * R6u: the stream wrapper behind Sealed::readable() («epsealed://<path>»): reads an encrypted file and gives its
 * content, decrypted chunk by chunk, read-only. A wrong byte, a wrong key, a file cut short or followed by anything
 * throws a RuntimeException out of the PHP call that reads it (hash_file, copy, fread …): never a different content.
 */
final class SealedStream
{
    /** @var resource|null set by PHP */
    public $context;

    /** @var resource|null */
    private $in = null;

    private string $state = '';

    private string $ad = '';

    private string $buffer = '';

    private bool $final = false;

    private string $path = '';

    public function stream_open(string $url, string $mode, int $options, ?string &$opened): bool
    {
        if (! in_array($mode, ['r', 'rb'], true)) {
            return false;
        }
        $this->path = Sealed::pathOf($url);
        $in = @fopen($this->path, 'rb');
        if ($in === false) {
            return false;
        }
        $head = (string) fread($in, Sealed::HEADER);
        if (strlen($head) !== Sealed::HEADER || ! str_starts_with($head, Sealed::MAGIC)) {
            fclose($in);
            throw new RuntimeException('Το '.basename($this->path).' δεν είναι κρυπτογραφημένο αρχείο αντιγράφου ή είναι κομμένο.');
        }
        try {
            $key = BackupKey::require(bin2hex(substr($head, 8, 8)));
        } catch (RuntimeException $e) {
            fclose($in);
            throw $e;
        }
        $this->ad = substr($head, 0, 16);
        $this->state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($head, 16), $key->secret());
        $this->in = $in;

        return true;
    }

    public function stream_read(int $count): string|false
    {
        while ($this->buffer === '' && ! $this->final) {
            $sealed = $this->readChunk();
            $open = sodium_crypto_secretstream_xchacha20poly1305_pull($this->state, $sealed, $this->ad);
            if ($open === false) {
                throw new RuntimeException('Το '.basename($this->path).' έχει αλλοιωθεί (δεν αποκρυπτογραφείται).');
            }
            [$this->buffer, $tag] = $open;
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                $this->final = true;
                if (fread($this->in, 1) !== '') {
                    throw new RuntimeException('Το '.basename($this->path).' έχει αλλοιωθεί (περιέχει κάτι μετά το τέλος του).');
                }
            }
        }
        $out = substr($this->buffer, 0, $count);
        $this->buffer = (string) substr($this->buffer, strlen($out));

        return $out;
    }

    public function stream_eof(): bool
    {
        return $this->final && $this->buffer === '';
    }

    public function stream_close(): void
    {
        if ($this->in !== null) {
            fclose($this->in);
            $this->in = null;
        }
        if ($this->state !== '') {
            sodium_memzero($this->state);
        }
    }

    /** @return array<int|string, int>|false */
    public function stream_stat(): array|false
    {
        return $this->in === null ? false : self::plain(fstat($this->in));
    }

    /** @return array<int|string, int>|false */
    public function url_stat(string $url, int $flags): array|false
    {
        $stat = @stat(Sealed::pathOf($url));

        return $stat === false ? false : self::plain($stat);
    }

    private function readChunk(): string
    {
        $want = Sealed::CHUNK + Sealed::OVERHEAD;
        $sealed = '';
        while (strlen($sealed) < $want && ! feof($this->in)) {
            $part = fread($this->in, $want - strlen($sealed));
            if ($part === false) {
                break;
            }
            $sealed .= $part;
        }
        if (strlen($sealed) < Sealed::OVERHEAD) {
            throw new RuntimeException('Το '.basename($this->path).' είναι κομμένο (λείπει το τέλος του).');
        }

        return $sealed;
    }

    /** A stat of the encrypted file, with the size of its content */
    private static function plain(array|false $stat): array|false
    {
        if ($stat === false) {
            return false;
        }
        $size = max(0, Sealed::plainSize((int) $stat['size']));
        $stat['size'] = $stat[7] = $size;

        return $stat;
    }
}
