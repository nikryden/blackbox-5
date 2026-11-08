<?php
declare(strict_types=1);

namespace BlackBox\Server\Http;

/** An error that becomes an HTTP response (RFC 9457 problem details for the API). */
final class HttpError extends \RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(
        public readonly int $status,
        public readonly string $title,
        public readonly string $detail = '',
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($title . ($detail !== '' ? ": $detail" : ''), $status);
    }

    /** @param array<string, string> $errors */
    public static function validation(array $errors): self
    {
        return new self(422, 'Validation failed', 'One or more fields are invalid.', $errors);
    }

    public static function notFound(string $what = 'Not found'): self
    {
        return new self(404, $what);
    }

    public static function forbidden(string $detail): self
    {
        return new self(403, 'Forbidden', $detail);
    }
}
