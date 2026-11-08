<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

use BlackBox\Server\Db;
use function BlackBox\Server\now;

final class Audit
{
    public function __construct(private readonly Db $db)
    {
    }

    public function log(string $actor, string $action, string $target = '', string $details = '', string $ip = ''): void
    {
        $this->db->run(
            'INSERT INTO audit_log (at, actor, action, target, details, ip) VALUES (?, ?, ?, ?, ?, ?)',
            [now(), mb_substr($actor, 0, 80), mb_substr($action, 0, 60), mb_substr($target, 0, 120), mb_substr($details, 0, 1000), substr($ip, 0, 45)],
        );
    }
}
