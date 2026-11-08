<?php
declare(strict_types=1);

namespace BlackBox\Server\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status = 200,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            $status,
            json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    public static function noContent(): self
    {
        return new self(204, '', ['Cache-Control' => 'no-store']);
    }

    public static function problem(HttpError $error): self
    {
        $body = ['type' => 'about:blank', 'title' => $error->title, 'status' => $error->status];
        if ($error->detail !== '') {
            $body['detail'] = $error->detail;
        }
        if ($error->errors !== []) {
            $body['errors'] = $error->errors;
        }
        $response = self::json($body, $error->status);
        $response->headers['Content-Type'] = 'application/problem+json; charset=utf-8';
        foreach ($error->headers as $name => $value) {
            $response->headers[$name] = $value;
        }
        return $response;
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, $html, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $location, int $status = 303): self
    {
        return new self($status, '', ['Location' => $location, 'Cache-Control' => 'no-store']);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
