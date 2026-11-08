<?php
declare(strict_types=1);

namespace BlackBox\Server\Mail;

/**
 * Sends e-mail. config.php 'mail':
 *   'transport' => 'smtp' | 'mail' (PHP mail()) | 'log' (writes .eml files to 'log_dir'; development only)
 *   'host', 'port', 'encryption' => 'ssl' | 'tls' | 'none', 'username', 'password', 'from', 'from_name'
 * one.com: host send.one.com, port 465, encryption ssl, username/password of a mailbox on the domain.
 */
final class Mailer
{
    private const TIMEOUT = 15;

    /** @param array<string, mixed> $settings */
    public function __construct(private readonly array $settings)
    {
    }

    public function isConfigured(): bool
    {
        return $this->from() !== '' && match ($this->transport()) {
            'smtp' => (string)($this->settings['host'] ?? '') !== '',
            default => true,
        };
    }

    public function transport(): string
    {
        $transport = (string)($this->settings['transport'] ?? 'mail');
        return in_array($transport, ['smtp', 'mail', 'log'], true) ? $transport : 'mail';
    }

    /** @throws MailException */
    public function send(string $to, string $subject, string $text, string $html): void
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new MailException('Invalid recipient address.');
        }
        if (!$this->isConfigured()) {
            throw new MailException('E-mail is not set up on this server (config.php \'mail\').');
        }
        [$headers, $body] = $this->compose($to, $subject, $text, $html);
        match ($this->transport()) {
            'smtp' => $this->sendSmtp($to, $headers, $body),
            'log' => $this->writeLog($to, $headers, $body),
            default => $this->sendMail($to, $subject, $headers, $body),
        };
    }

    /**
     * Builds a multipart/alternative message (text + HTML), CRLF line endings.
     * @return array{list<string>, string} headers (without To/Subject for mail()), body
     */
    public function compose(string $to, string $subject, string $text, string $html): array
    {
        $boundary = 'bb-' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($this->from(), '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . self::address($this->from(), (string)($this->settings['from_name'] ?? 'BlackBox')),
            'To: ' . $to,
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'Auto-Submitted: auto-generated',
        ];
        $part = static fn(string $type, string $content) => "--$boundary\r\n"
            . "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode(self::crlf($content)) . "\r\n";
        $body = $part('text/plain', $text) . $part('text/html', $html) . "--$boundary--\r\n";
        return [$headers, $body];
    }

    private function from(): string
    {
        $from = (string)($this->settings['from'] ?? '');
        return filter_var($from, FILTER_VALIDATE_EMAIL) === false ? '' : $from;
    }

    // ----- transports -----

    /** @param list<string> $headers */
    private function sendMail(string $to, string $subject, array $headers, string $body): void
    {
        $extra = array_values(array_filter($headers, fn($h) => !str_starts_with($h, 'To:') && !str_starts_with($h, 'Subject:')));
        if (!@mail($to, self::encodeHeader($subject), $body, implode("\r\n", $extra), '-f' . $this->from())) {
            throw new MailException('PHP mail() could not send the message.');
        }
    }

    /** @param list<string> $headers */
    private function writeLog(string $to, array $headers, string $body): void
    {
        $dir = (string)($this->settings['log_dir'] ?? sys_get_temp_dir() . '/blackbox-mail');
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new MailException('Cannot create the mail log folder.');
        }
        $file = $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
        file_put_contents($file, implode("\r\n", $headers) . "\r\n\r\n" . $body);
    }

    /** @param list<string> $headers */
    private function sendSmtp(string $to, array $headers, string $body): void
    {
        $host = (string)$this->settings['host'];
        $encryption = (string)($this->settings['encryption'] ?? 'ssl');
        $port = (int)($this->settings['port'] ?? ($encryption === 'ssl' ? 465 : 587));
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $socket = @stream_socket_client(
            ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port,
            $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context,
        );
        if ($socket === false) {
            throw new MailException("Cannot connect to the mail server $host:$port ($errstr).");
        }
        stream_set_timeout($socket, self::TIMEOUT);
        try {
            $this->expect($socket, 220);
            $hello = 'EHLO ' . (gethostname() ?: 'localhost');
            $this->command($socket, $hello, 250);
            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new MailException('STARTTLS failed.');
                }
                $this->command($socket, $hello, 250);
            }
            $user = (string)($this->settings['username'] ?? '');
            if ($user !== '') {
                $this->command($socket, 'AUTH LOGIN', 334);
                $this->command($socket, base64_encode($user), 334);
                $this->command($socket, base64_encode((string)($this->settings['password'] ?? '')), 235, secret: true);
            }
            $this->command($socket, 'MAIL FROM:<' . $this->from() . '>', 250);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', 354);
            // Dot-stuffing: a line starting with "." gets a second one.
            $data = preg_replace('/^\./m', '..', implode("\r\n", $headers) . "\r\n\r\n" . $body) ?? '';
            $this->command($socket, rtrim($data, "\r\n") . "\r\n.", 250);
            @fwrite($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param resource $socket
     * @param int|list<int> $expect
     */
    private function command($socket, string $line, int|array $expect, bool $secret = false): void
    {
        if (@fwrite($socket, $line . "\r\n") === false) {
            throw new MailException('The mail server closed the connection.');
        }
        $this->expect($socket, $expect, $secret ? 'AUTH' : (strtok($line, ' :') ?: ''));
    }

    /**
     * Reads a (multi-line) reply and checks its code.
     * @param resource $socket
     * @param int|list<int> $expect
     */
    private function expect($socket, int|array $expect, string $after = ''): void
    {
        $reply = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int)substr($reply, 0, 3);
        if (!in_array($code, (array)$expect, true)) {
            $what = $after === 'AUTH' ? 'The mail server did not accept the username or password' : 'The mail server refused ' . ($after ?: 'the connection');
            throw new MailException($what . ': ' . trim(substr($reply, 0, 200)));
        }
    }

    // ----- encoding -----

    private static function address(string $email, string $name): string
    {
        $name = trim(str_replace(["\r", "\n", '"'], '', $name));
        return $name === '' ? $email : self::encodeHeader($name) . " <$email>";
    }

    /** RFC 2047 for non-ASCII; also removes line breaks (no header injection). */
    public static function encodeHeader(string $value): string
    {
        $value = preg_replace('/[\r\n]+/', ' ', $value) ?? '';
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private static function crlf(string $text): string
    {
        return preg_replace("/\r\n|\r|\n/", "\r\n", $text) ?? $text;
    }
}
