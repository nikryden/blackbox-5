<?php
declare(strict_types=1);

namespace BlackBox\Server;

/**
 * Site settings the admin can change (table `settings`). Read once per request.
 * Before migration 2 the table does not exist; then the old behaviour applies (computers need approval).
 */
final class Settings
{
    public const REGISTRATION_OPEN = 'registration_open';
    public const REQUIRE_APP_APPROVAL = 'require_app_approval';
    public const REQUIRE_USER_2FA = 'require_user_2fa';
    /** The public address of the site; overrides config site_url when set. */
    public const SITE_URL = 'site_url';
    /** E-mail settings saved on the admin Settings page (override config 'mail'; the password is encrypted). */
    public const MAIL_KEYS = ['transport', 'host', 'port', 'encryption', 'username', 'password', 'from', 'from_name'];

    /** Values used when a setting is missing. */
    private const DEFAULTS = [
        self::REGISTRATION_OPEN => '1',
        self::REQUIRE_APP_APPROVAL => '0',
        self::REQUIRE_USER_2FA => '0',
    ];

    /** @var array<string, string>|null */
    private ?array $values = null;
    private bool $hasTable = true;

    public function __construct(private readonly Db $db)
    {
    }

    public function get(string $name): string
    {
        $values = $this->load();
        if (!$this->hasTable && $name === self::REQUIRE_APP_APPROVAL) {
            return '1';
        }
        return $values[$name] ?? self::DEFAULTS[$name] ?? '';
    }

    public function bool(string $name): bool
    {
        return $this->get($name) === '1';
    }

    /** False until migration 2 is applied (no accounts yet). */
    public function accountsAvailable(): bool
    {
        $this->load();
        return $this->hasTable;
    }

    public function set(string $name, string|bool $value, string $by): void
    {
        $value = is_bool($value) ? ($value ? '1' : '0') : $value;
        $this->db->run(
            'INSERT INTO settings (name, value, updated_at, updated_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
            [$name, $value, now(), $by],
        );
        $this->values = null;
    }

    /**
     * Mail settings: config 'mail', with anything saved on the admin Settings page on top.
     * @param array<string, mixed> $fromConfig
     * @return array<string, mixed>
     */
    public function mail(array $fromConfig, \BlackBox\Server\Security\Crypto $crypto): array
    {
        $mail = $fromConfig;
        foreach (self::MAIL_KEYS as $key) {
            $value = $this->get('mail_' . $key);
            if ($value === '') {
                continue;
            }
            if ($key === 'password') {
                try {
                    $value = $crypto->decrypt($value);
                } catch (\RuntimeException) {
                    continue;
                }
            }
            $mail[$key] = $key === 'port' ? (int)$value : $value;
        }
        return $mail;
    }

    /** @return array<string, string> */
    private function load(): array
    {
        if ($this->values === null) {
            try {
                $this->values = [];
                foreach ($this->db->all('SELECT name, value FROM settings') as $row) {
                    $this->values[(string)$row['name']] = (string)$row['value'];
                }
            } catch (\PDOException $e) {
                if ($e->getCode() !== '42S02') { // table does not exist
                    throw $e;
                }
                $this->hasTable = false;
            }
        }
        return $this->values;
    }
}
