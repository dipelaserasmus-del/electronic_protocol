<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * R6u: an encrypted file of the full backups (sodium's secretstream, XChaCha20-Poly1305, one stream per file).
 *
 *   "EPBKENC1" (8 bytes) | the key's fingerprint (8 bytes) | the stream's header (24 bytes) | chunks
 *
 * Each chunk is CHUNK bytes of the content (the last one fewer, maybe none) and 17 bytes of authentication; the last
 * is marked final. So a changed byte, a wrong key, a file cut short or with something added are all refused, never
 * read as a different content. The magic and the fingerprint are authenticated with every chunk.
 *
 * Reading: readable() turns a path into one PHP reads through SealedStream (hash_file, copy, fopen, readfile), the
 * content decrypted on the way, nothing written; gzopen() and ZipArchive cannot read such a stream, so their callers
 * use unsealTo() into a temporary file. The size of the content follows from the file's size (plainSize()).
 */
final class Sealed
{
    public const MAGIC = 'EPBKENC1';

    /** The suffix of the backups' own encrypted files: manifest.json.enc, database.sql.gz.enc, year-<y>.zip.enc */
    public const SUFFIX = '.enc';

    public const CHUNK = 65536;

    public const HEADER = 8 + 8 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

    public const OVERHEAD = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

    private const SCHEME = 'epsealed';

    /** The size of the encrypted file of $size bytes */
    public static function sealedSize(int $size): int
    {
        return self::HEADER + $size + self::OVERHEAD * (intdiv($size, self::CHUNK) + 1);
    }

    /** The size of the content of an encrypted file of $sealed bytes (-1: not a size an encrypted file can have) */
    public static function plainSize(int $sealed): int
    {
        $rest = $sealed - self::HEADER - self::OVERHEAD;
        if ($rest < 0) {
            return -1;
        }
        $size = $sealed - self::HEADER - self::OVERHEAD * (intdiv($rest, self::CHUNK + self::OVERHEAD) + 1);

        return self::sealedSize($size) === $sealed ? $size : -1;
    }

    /** The fingerprint of the key a file was encrypted with; null when it is not encrypted (or cannot be read) */
    public static function fingerprint(string $path): ?string
    {
        $in = @fopen($path, 'rb');
        if ($in === false) {
            return null;
        }
        $head = (string) fread($in, 16);
        fclose($in);

        return strlen($head) === 16 && str_starts_with($head, self::MAGIC) ? bin2hex(substr($head, 8)) : null;
    }

    public static function isSealed(string $path): bool
    {
        return self::fingerprint($path) !== null;
    }

    /** A path PHP reads the content through: the file itself when it is not encrypted */
    public static function readable(string $path): string
    {
        if (! self::isSealed($path)) {
            return $path;
        }
        self::register();

        return self::SCHEME.'://'.$path;
    }

    /** The SHA-256 of the content; null when the file is missing, damaged, or its key is not in .env */
    public static function hashFile(string $path): ?string
    {
        try {
            $hash = @hash_file('sha256', self::readable($path));

            return is_string($hash) ? $hash : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    /** The whole content (a manifest); throws when it cannot be read */
    public static function contents(string $path): string
    {
        $text = @file_get_contents(self::readable($path));
        if ($text === false) {
            throw new RuntimeException('Δεν διαβάζεται το '.basename($path).'.');
        }

        return $text;
    }

    /**
     * The content written decrypted to $target (a temporary file of the server, for gzopen / ZipArchive)
     *
     * @return string its SHA-256
     */
    public static function unsealTo(string $path, string $target): string
    {
        $in = @fopen(self::readable($path), 'rb');
        $out = $in === false ? false : @fopen($target, 'xb');
        if ($in === false || $out === false) {
            if ($in !== false) {
                fclose($in);
            }
            throw new RuntimeException('Δεν αποκρυπτογραφείται το '.basename($path).'.');
        }
        $ctx = hash_init('sha256');
        try {
            while (! feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === false || ($chunk !== '' && fwrite($out, $chunk) !== strlen($chunk))) {
                    throw new RuntimeException('Δεν γράφεται το '.basename($target).' (γεμάτος δίσκος;).');
                }
                hash_update($ctx, $chunk);
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($target);
            throw $e;
        } finally {
            fclose($in);
        }
        fclose($out);

        return hash_final($ctx);
    }

    /**
     * $source encrypted into $target (written whole or not at all: a temporary name, renamed)
     *
     * @return array{sha256: string, size: int} of the content
     */
    public static function sealFile(string $source, string $target, BackupKey $key): array
    {
        $in = @fopen($source, 'rb');
        if ($in === false) {
            throw new RuntimeException('Δεν διαβάζεται το '.basename($source).'.');
        }
        try {
            return self::write($target, $key, function (SealWriter $w) use ($in, $source) {
                while (! feof($in)) {
                    $chunk = fread($in, 1 << 20);
                    if ($chunk === false) {
                        throw new RuntimeException('Δεν διαβάζεται το '.basename($source).'.');
                    }
                    $w->write($chunk);
                }
            });
        } finally {
            fclose($in);
        }
    }

    /** @return array{sha256: string, size: int} */
    public static function sealString(string $content, string $target, BackupKey $key): array
    {
        return self::write($target, $key, fn (SealWriter $w) => $w->write($content));
    }

    /**
     * Z38: $fill writes the content to the SealWriter it is given, a piece at a time; $target is written whole or not at
     * all (a temporary name beside it, renamed), encrypted on the way
     *
     * @return array{sha256: string, size: int} of the content
     */
    public static function write(string $target, BackupKey $key, callable $fill): array
    {
        $tmp = dirname($target).'/.seal-'.bin2hex(random_bytes(6));
        $out = @fopen($tmp, 'xb');
        if ($out === false) {
            throw new RuntimeException('Δεν γράφεται στον φάκελο '.dirname($target).' (δικαιώματα ή γεμάτος δίσκος).');
        }
        try {
            $writer = new SealWriter($out, $key);
            $fill($writer);
            $result = $writer->finish();
            if (! fflush($out)) {
                throw new RuntimeException('Δεν γράφεται στον φάκελο '.dirname($target).' (γεμάτος δίσκος;).');
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($tmp);
            throw $e;
        }
        fclose($out);
        clearstatcache(true, $tmp);
        if (filesize($tmp) !== self::sealedSize($result['size']) || ! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Δεν γράφεται στον φάκελο '.dirname($target).' (γεμάτος δίσκος;).');
        }

        return $result;
    }

    private static function register(): void
    {
        if (! in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, SealedStream::class);
        }
    }

    /** The path inside a readable() URL */
    public static function pathOf(string $url): string
    {
        return substr($url, strlen(self::SCHEME) + 3);
    }
}
