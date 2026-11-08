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

    /**
     * The public address of the site, e.g. https://blackbox5.nrc-gbg.se, for links in e-mails.
     * Taken from config (site_url), never from the request's Host header (that could be forged).
     */
    public function siteUrl(): string
    {
        $url = rtrim((string)$this->get('site_url', ''), '/');
        if ($url === '') {
            $host = (string)($_SERVER['SERVER_NAME'] ?? 'localhost');
            $url = ($this->get('require_https', true) ? 'https://' : 'http://') . $host . $this->basePath();
        }
        return $url;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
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
