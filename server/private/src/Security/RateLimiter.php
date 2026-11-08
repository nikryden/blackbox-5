<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

use BlackBox\Server\Db;
use BlackBox\Server\Http\HttpError;

/** Fixed-window counters in the database (works on shared hosting without Redis/APCu). */
final class RateLimiter
{
    public function __construct(private readonly Db $db)
    {
    }

    /** Counts a hit; returns false when the limit for this window is exceeded. */
    public function hit(string $bucket, int $limit, int $windowSeconds): bool
    {
        $window = intdiv(time(), $windowSeconds) * $windowSeconds;
        $bucket = substr($bucket, 0, 160);
        $this->db->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = IF(window_start = VALUES(window_start), hits + 1, 1),
                                     window_start = VALUES(window_start)',
            [$bucket, $window],
        );
        $hits = (int)$this->db->value('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket]);
        return $hits <= $limit;
    }

    /** Current count without adding a hit. */
    public function count(string $bucket, int $windowSeconds): int
    {
        $window = intdiv(time(), $windowSeconds) * $windowSeconds;
        return (int)($this->db->value('SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?', [substr($bucket, 0, 160), $window]) ?? 0);
    }

    public function clear(string $bucket): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = ?', [substr($bucket, 0, 160)]);
    }

    /** Throws 429 when over the limit. */
    public function enforce(string $bucket, int $limit, int $windowSeconds): void
    {
        if (!$this->hit($bucket, $limit, $windowSeconds)) {
            throw new HttpError(429, 'Too many requests', 'Slow down and try again later.', [], [
                'Retry-After' => (string)($windowSeconds - time() % $windowSeconds),
            ]);
        }
    }

    /** Removes old counters now and then. */
    public function cleanup(): void
    {
        if (random_int(1, 200) === 1) {
            $this->db->run('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
        }
    }
}
