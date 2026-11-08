<?php
declare(strict_types=1);

namespace BlackBox\Server\Api;

/**
 * Who is making a change through the API:
 *  - a desktop app with a signed-in user (signed request + device token),
 *  - the game web with a signed-in user (session cookie + CSRF header), or
 *  - an approved app without a user (only while the admin requires approving computers; the old way).
 */
final class Caller
{
    /**
     * @param array<string, mixed>|null $app
     * @param array<string, mixed>|null $user (with player_id)
     * @param 'app'|'web' $source
     */
    public function __construct(
        public readonly ?array $app,
        public readonly ?array $user,
        public readonly string $source,
    ) {
    }

    public function appId(): ?string
    {
        return $this->app === null ? null : (string)$this->app['id'];
    }

    /** For the audit log. */
    public function actor(): string
    {
        return $this->user !== null ? 'user:' . $this->user['username'] : 'app:' . ($this->app['id'] ?? '?');
    }

    /** A key for rate limits. */
    public function bucket(): string
    {
        return $this->user !== null ? 'user:' . $this->user['id'] : 'app:' . ($this->app['id'] ?? '?');
    }
}
