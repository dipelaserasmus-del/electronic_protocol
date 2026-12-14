<?php

namespace App\Services\Backups;

use RuntimeException;

/**
 * R6u (owner, 2026-12-04): the key of the full backups' encryption. 32 random bytes, written as 44 characters
 * (base64) in .env (`BACKUP_KEY`), never on the backup disk: printable, or kept in a password manager. Keys replaced
 * by a newer one stay in `BACKUP_OLD_KEYS` (comma separated), so the backups made with them can still be read.
 *
 * From the key, three separate keys (sodium's key derivation): one encrypts, one names the store's files (their names
 * are not the plain hashes, so they say nothing about the content), and one gives the fingerprint: 16 hex characters
 * in every encrypted file and in the manifest, shown on the page, which tells which key a backup needs without
 * revealing it.
 */
final class BackupKey
{
    private const CONTEXT = 'EPbackup';

    private function __construct(public readonly string $fingerprint, private string $secret, private string $names) {}

    /** A new key, as it goes into .env */
    public static function generate(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES));
    }

    /** The key written in .env (44 characters), or null when it is not one */
    public static function fromString(string $text): ?self
    {
        $raw = base64_decode(trim($text), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_KDF_KEYBYTES) {
            return null;
        }
        $fingerprint = bin2hex(substr(sodium_crypto_kdf_derive_from_key(32, 3, self::CONTEXT, $raw), 0, 8));

        return new self($fingerprint, sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 1, self::CONTEXT, $raw),
            sodium_crypto_kdf_derive_from_key(32, 2, self::CONTEXT, $raw));
    }

    /** The key new backups are encrypted with (BACKUP_KEY); null when there is none or it is not a key */
    public static function current(): ?self
    {
        $text = (string) config('backups.key', '');

        return $text === '' ? null : self::fromString($text);
    }

    /** Why BACKUP_KEY cannot be used, or null when it can */
    public static function problem(bool $english = false): ?string
    {
        $text = trim((string) config('backups.key', ''));
        if ($text === '') {
            return $english ? 'No key is set (BACKUP_KEY in the server\'s .env; ./ops.sh backup-key).'
                : 'Δεν έχει οριστεί κλειδί (BACKUP_KEY στο .env του διακομιστή· ./ops.sh backup-key).';
        }
        if (self::fromString($text) !== null) {
            return null;
        }

        return $english ? 'BACKUP_KEY in .env is not a valid key (44 characters; ./ops.sh backup-key).'
            : 'Το BACKUP_KEY του .env δεν είναι έγκυρο κλειδί (44 χαρακτήρες· ./ops.sh backup-key).';
    }

    /** The key with this fingerprint: BACKUP_KEY or one of BACKUP_OLD_KEYS */
    public static function find(string $fingerprint): ?self
    {
        $texts = array_merge([(string) config('backups.key', '')], explode(',', (string) config('backups.old_keys', '')));
        foreach ($texts as $text) {
            $key = trim($text) === '' ? null : self::fromString($text);
            if ($key !== null && hash_equals($key->fingerprint, $fingerprint)) {
                return $key;
            }
        }

        return null;
    }

    /** The key with this fingerprint, or why there is none */
    public static function require(string $fingerprint): self
    {
        return self::find($fingerprint) ?? throw new RuntimeException('Το αντίγραφο είναι κρυπτογραφημένο με το κλειδί '
            .self::display($fingerprint).', που δεν υπάρχει στο .env του διακομιστή (BACKUP_KEY ή BACKUP_OLD_KEYS).');
    }

    /** A fingerprint as people read it: A1B2-C3D4-E5F6-0789 */
    public static function display(string $fingerprint): string
    {
        return implode('-', str_split(strtoupper($fingerprint), 4));
    }

    /** The name of a file in the store: keyed, so the names say nothing about the files */
    public function name(string $sha256): string
    {
        return hash_hmac('sha256', $sha256, $this->names);
    }

    /** @internal the encryption key itself, for Sealed only */
    public function secret(): string
    {
        return $this->secret;
    }

    public function __debugInfo(): array
    {
        return ['fingerprint' => $this->fingerprint];
    }
}
