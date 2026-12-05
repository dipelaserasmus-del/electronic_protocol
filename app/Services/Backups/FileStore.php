<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * R6q: the full backups' shared file store, <root>/store/<first two hex>/<sha256>: every file once, by its content.
 * A backup lists the files it needs (its manifest); a file copied for one backup serves every later backup that has it
 * unchanged, so a new backup costs its database and the files that are new since the last one, not all the years again.
 * Files are written under a temporary name and renamed when complete and their hash is known, so the store never holds
 * a half-written file under a real name. Nothing but collect() removes a file, and only one no manifest lists.
 *
 * R6u: with a key (an encrypted backup) each file is stored encrypted (Sealed) under a name made from its hash with the
 * key (BackupKey::name()), so the names say nothing about the content and each file is still kept once per key. The
 * manifest keeps the content's SHA-256; has() compares the encrypted size, intact() decrypts and hashes the content.
 */
final class FileStore
{
    public const DIR = 'store';

    private const HASH = '/^[0-9a-f]{64}$/';

    public function __construct(private string $root, private ?BackupKey $key = null) {}

    /**
     * R6u: the store as a backup's manifest names it: encrypted with the key of its fingerprint (which must be in .env),
     * or plain
     */
    public static function for(string $root, array $manifest): self
    {
        $fingerprint = $manifest['encryption']['key'] ?? null;

        return new self($root, is_string($fingerprint) ? BackupKey::require($fingerprint) : null);
    }

    public function key(): ?BackupKey
    {
        return $this->key;
    }

    /** The file's name in the store: its hash, or (encrypted) the keyed name */
    public function name(string $hash): string
    {
        if (! preg_match(self::HASH, $hash)) {
            throw new RuntimeException('Μη έγκυρο αποτύπωμα αρχείου.');
        }

        return $this->key === null ? $hash : $this->key->name($hash);
    }

    /** A path PHP reads the file's content through (decrypted on the way when encrypted) */
    public function source(string $hash): string
    {
        $path = $this->path($hash);

        return $this->key === null ? $path : Sealed::readable($path);
    }

    /** The size the stored file has for content of $size bytes */
    private function storedSize(int $size): int
    {
        return $this->key === null ? $size : Sealed::sealedSize($size);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function path(string $hash): string
    {
        $name = $this->name($hash);

        return $this->root.'/'.self::DIR.'/'.substr($name, 0, 2).'/'.$name;
    }

    public function has(string $hash, int $size): bool
    {
        $path = $this->path($hash);
        clearstatcache(true, $path);

        return is_file($path) && filesize($path) === $this->storedSize($size);
    }

    /**
     * Copies $source into the store, hashing it on the way.
     *
     * @return array{sha256: string, size: int, new: bool} new: the store did not have it
     */
    public function put(string $source): array
    {
        $dir = $this->root.'/'.self::DIR;
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Δεν δημιουργείται ο φάκελος $dir.");
        }
        $in = @fopen($source, 'rb');
        if ($in === false) {
            clearstatcache(true, $source);
            // review of R6q: only a file that is gone is left out; one that is there but cannot be read fails the backup
            throw file_exists($source) ? new RuntimeException("Δεν διαβάζεται το αρχείο $source (δικαιώματα;).") : new FileVanished($source);
        }
        $tmp = $dir.'/.tmp-'.bin2hex(random_bytes(8));
        $out = @fopen($tmp, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException("Δεν γράφεται στον φάκελο $dir (δικαιώματα ή γεμάτος δίσκος).");
        }
        $ctx = hash_init('sha256');
        $size = 0;
        $sealer = $this->key === null ? null : new SealWriter($out, $this->key);
        try {
            while (! feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === false) {
                    throw new RuntimeException("Δεν διαβάζεται το $source.");
                }
                if ($chunk === '') {
                    continue;
                }
                if ($sealer !== null) {
                    $sealer->write($chunk);
                } elseif (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException("Δεν γράφεται στον φάκελο $dir (γεμάτος δίσκος;).");
                }
                hash_update($ctx, $chunk);
                $size += strlen($chunk);
            }
            $sealer?->finish();
            if (! fflush($out)) {
                throw new RuntimeException("Δεν γράφεται στον φάκελο $dir (γεμάτος δίσκος;).");
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($tmp);
            throw $e;
        } finally {
            fclose($in);
        }
        fclose($out);
        $hash = hash_final($ctx);
        // already stored: the fresh copy, whose hash was just computed, still takes its place (review of R6q: a stored
        // copy damaged without changing its size is repaired, not trusted); the same cost as deleting it
        $new = ! $this->has($hash, $size);
        $target = $this->path($hash);
        if (! is_dir(dirname($target))) {
            @mkdir(dirname($target), 0775, true);
        }
        clearstatcache(true, $tmp);
        if (filesize($tmp) !== $this->storedSize($size) || ! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException("Δεν γράφεται στον φάκελο $dir (γεμάτος δίσκος;).");
        }

        return ['sha256' => $hash, 'size' => $size, 'new' => $new];
    }

    /**
     * Review of R6q: a stored copy whose own content no longer has its hash is removed, so the next backup copies the file
     * again from the disk. Only then: a manifest that is wrong about it (its size) must not remove a good copy other
     * backups share. True when it was removed.
     */
    public function discardIfDamaged(string $hash): bool
    {
        $path = $this->path($hash);
        if (! is_file($path) || $this->contentHash($hash) === $hash) {
            return false;
        }

        return @unlink($path);
    }

    /** Reads the stored file again: true when its content still has its hash */
    public function intact(string $hash, int $size): bool
    {
        return $this->has($hash, $size) && $this->contentHash($hash) === $hash;
    }

    /** The SHA-256 of the stored content (R6u: decrypted; null when it does not decrypt: damaged) */
    private function contentHash(string $hash): ?string
    {
        $path = $this->path($hash);

        return $this->key === null ? (@hash_file('sha256', $path) ?: null) : Sealed::hashFile($path);
    }

    /**
     * Removes the files no manifest lists, and the temporary files of a backup that was cut off.
     *
     * @param  array<string, true>  $keep  the names still needed (name(): the hash, or the keyed name of an encrypted backup)
     * @return array{files: int, bytes: int}
     */
    public function collect(array $keep): array
    {
        $removed = ['files' => 0, 'bytes' => 0];
        foreach ($this->entries() as $path => $name) {
            if (isset($keep[$name])) {
                continue;
            }
            $size = (int) @filesize($path);
            if (@unlink($path)) {
                $removed['files']++;
                $removed['bytes'] += $size;
            }
        }

        return $removed;
    }

    /** The bytes the store holds */
    public function bytes(): int
    {
        $bytes = 0;
        foreach ($this->entries() as $path => $name) {
            $bytes += (int) @filesize($path);
        }

        return $bytes;
    }

    /** @return \Generator<string, string> path => file name (a hash, or a «.tmp-» left over) */
    private function entries(): \Generator
    {
        $dir = $this->root.'/'.self::DIR;
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $sub) {
            $path = $dir.'/'.$sub;
            if (str_starts_with($sub, '.tmp-') && is_file($path)) {
                yield $path => $sub;
            } elseif (preg_match('/^[0-9a-f]{2}$/', $sub) && is_dir($path)) {
                foreach (scandir($path) ?: [] as $name) {
                    if (is_file($path.'/'.$name)) {
                        yield $path.'/'.$name => $name;
                    }
                }
            }
        }
    }
}
