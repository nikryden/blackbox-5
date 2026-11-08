<?php
declare(strict_types=1);

namespace BlackBox\Server\Http;

final class Request
{
    public const MAX_BODY_BYTES = 65536;

    /** @var array<string, string> lower-case header names */
    private array $headers;
    private ?string $body = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $uri,        // full request URI as sent (path + query), used for signatures
        public readonly string $path,       // path relative to base_path, starting with '/'
        public readonly array $query,
        public readonly array $form,
        array $headers,
        public readonly string $ip,
        public readonly bool $https,
        ?string $body = null,
    ) {
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->body = $body;
    }

    public static function fromGlobals(string $basePath, bool $trustProxy): self
    {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '/');
        $path = rawurldecode($path);
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $path = '/' . trim($path, '/');
        $path = preg_replace('~^/index\.php~', '', $path) ?: '/';
        if ($path === '') {
            $path = '/';
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = (string)$value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = (string)$_SERVER['CONTENT_TYPE'];
        }

        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
        if ($trustProxy) {
            $forwarded = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
            if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
                $ip = $forwarded;
            }
            $https = $https || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        }

        return new self(
            strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $uri,
            $path,
            $_GET,
            $_POST,
            $headers,
            $ip,
            $https,
        );
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /** Raw body (at most MAX_BODY_BYTES). */
    public function body(): string
    {
        if ($this->body === null) {
            $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($length > self::MAX_BODY_BYTES) {
                throw new HttpError(413, 'Request too large');
            }
            $body = file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
            if ($body !== false && strlen($body) > self::MAX_BODY_BYTES) {
                throw new HttpError(413, 'Request too large');
            }
            $this->body = $body === false ? '' : $body;
        }
        return $this->body;
    }

    /** The JSON body as an object (array). Throws 400 for anything else. @return array<string, mixed> */
    public function json(): array
    {
        $body = $this->body();
        if ($body === '') {
            return [];
        }
        if (!str_contains(strtolower($this->header('Content-Type')), 'application/json')) {
            throw new HttpError(415, 'Unsupported media type', 'Send JSON with Content-Type: application/json.');
        }
        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpError(400, 'Invalid JSON');
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new HttpError(400, 'Invalid JSON', 'The body must be a JSON object.');
        }
        return $data;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    public function queryInt(string $key, int $default, int $min, int $max): int
    {
        $value = $this->query[$key] ?? null;
        if (!is_string($value) || !preg_match('/^\d{1,9}$/', $value)) {
            return $default;
        }
        return max($min, min($max, (int)$value));
    }

    public function formString(string $key): string
    {
        $value = $this->form[$key] ?? '';
        return is_string($value) ? $value : '';
    }
}
