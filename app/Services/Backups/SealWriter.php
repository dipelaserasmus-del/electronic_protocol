<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * R6u: writes an encrypted file (Sealed's format) to an open handle, a piece at a time: the content in, the SHA-256 and
 * the size of the content out (the store names a file by it). finish() writes the last, final chunk.
 */
final class SealWriter
{
    private string $state;

    private string $ad;

    private string $pending = '';

    private int $size = 0;

    private \HashContext $hash;

    private bool $finished = false;

    /** @param  resource  $out */
    public function __construct(private $out, BackupKey $key)
    {
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key->secret());
        $this->ad = Sealed::MAGIC.hex2bin($key->fingerprint);
        $this->hash = hash_init('sha256');
        $this->put($this->ad.$header);
    }

    public function write(string $data): void
    {
        if ($data === '') {
            return;
        }
        hash_update($this->hash, $data);
        $this->size += strlen($data);
        $this->pending .= $data;
        // a chunk is written only when more content follows it: the last one must be marked final
        while (strlen($this->pending) > Sealed::CHUNK) {
            $this->push(substr($this->pending, 0, Sealed::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->pending = substr($this->pending, Sealed::CHUNK);
        }
    }

    /** @return array{sha256: string, size: int} */
    public function finish(): array
    {
        if (! $this->finished) {
            if (strlen($this->pending) === Sealed::CHUNK) {
                $this->push($this->pending, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                $this->pending = '';
            }
            $this->push($this->pending, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            $this->pending = '';
            $this->finished = true;
        }

        return ['sha256' => hash_final(hash_copy($this->hash)), 'size' => $this->size];
    }

    private function push(string $chunk, int $tag): void
    {
        $this->put(sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $chunk, $this->ad, $tag));
    }

    private function put(string $bytes): void
    {
        if (@fwrite($this->out, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Δεν γράφεται το κρυπτογραφημένο αρχείο (γεμάτος δίσκος;).');
        }
    }
}
