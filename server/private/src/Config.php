<?php
declare(strict_types=1);

namespace BlackBox\Server;

final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException("Missing config file: copy config.sample.php to config.php.");
        }
        $values = require $file;
        if (!is_array($values)) {
            throw new \RuntimeException('config.php must return an array.');
        }
        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function basePath(): string
    {
        return rtrim((string)$this->get('base_path', ''), '/');
    }

    public function debug(): bool
    {
        return (bool)$this->get('debug', false);
    }

    /** The 32-byte key that encrypts 2FA secrets. */
    public function secretKey(): string
    {
        $raw = base64_decode((string)$this->get('secret_key', ''), true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new \RuntimeException('config secret_key must be 32 random bytes, base64 encoded.');
        }
        return $raw;
    }
}
