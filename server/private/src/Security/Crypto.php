<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

/** AES-256-GCM encryption for small secrets stored in the database (e.g. 2FA secrets). */
final class Crypto
{
    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== 32) {
            throw new \InvalidArgumentException('Key must be 32 bytes.');
        }
    }

    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, 'blackbox', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $value): string
    {
        if (!str_starts_with($value, 'v1:')) {
            throw new \RuntimeException('Unknown secret format.');
        }
        $raw = base64_decode(substr($value, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            throw new \RuntimeException('Damaged secret.');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'blackbox');
        if ($plain === false) {
            throw new \RuntimeException('Secret could not be decrypted (wrong secret_key?).');
        }
        return $plain;
    }

    /** A random token for URLs/forms. */
    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
