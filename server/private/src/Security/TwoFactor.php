<?php
declare(strict_types=1);

namespace BlackBox\Server\Security;

use BlackBox\Server\Db;

/**
 * TOTP two-factor authentication and recovery codes, shared by admins and users.
 * Rows need: id, totp_secret (encrypted), totp_last_step, recovery_codes (JSON array of SHA-256 hashes).
 */
final class TwoFactor
{
    public const RECOVERY_CODE_COUNT = 10;

    /** @param 'admins'|'users' $table */
    public function __construct(private readonly Db $db, private readonly Crypto $crypto, private readonly string $table)
    {
        if (!in_array($table, ['admins', 'users'], true)) {
            throw new \InvalidArgumentException('Unknown table');
        }
    }

    /**
     * Checks a sign-in code: the current authenticator code, or an unused recovery code (which is then spent).
     * @param array<string, mixed> $row
     * @return 'totp'|'recovery code'|null how the code was accepted, or null when it is wrong
     */
    public function verify(array $row, string $code): ?string
    {
        if (!$row['totp_secret']) {
            return null;
        }
        $code = trim($code);
        $secret = $this->crypto->decrypt((string)$row['totp_secret']);
        $step = Totp::verify($secret, $code, (int)$row['totp_last_step']);
        if ($step !== null) {
            $this->db->run("UPDATE {$this->table} SET totp_last_step = ? WHERE id = ?", [$step, $row['id']]);
            return 'totp';
        }
        $hashes = json_decode((string)($row['recovery_codes'] ?? '[]'), true) ?: [];
        $hash = self::hashRecovery($code);
        foreach ($hashes as $i => $stored) {
            if (is_string($stored) && hash_equals($stored, $hash)) {
                unset($hashes[$i]);
                $this->db->run("UPDATE {$this->table} SET recovery_codes = ? WHERE id = ?", [json_encode(array_values($hashes)), $row['id']]);
                return 'recovery code';
            }
        }
        return null;
    }

    /**
     * Turns 2FA on once the person proved they scanned the secret (a valid code).
     * @return list<string>|null the new recovery codes to show once, or null when the code is wrong
     */
    public function enable(string|int $id, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, trim($code));
        if ($step === null) {
            return null;
        }
        $codes = self::newRecoveryCodes();
        $this->db->run(
            "UPDATE {$this->table} SET totp_secret = ?, totp_last_step = ?, recovery_codes = ? WHERE id = ?",
            [$this->crypto->encrypt($secret), $step, self::hashAll($codes), $id],
        );
        return $codes;
    }

    public function disable(string|int $id): void
    {
        $this->db->run("UPDATE {$this->table} SET totp_secret = NULL, totp_last_step = 0, recovery_codes = NULL WHERE id = ?", [$id]);
    }

    /** @return list<string> new recovery codes (the old ones stop working) */
    public function replaceRecoveryCodes(string|int $id): array
    {
        $codes = self::newRecoveryCodes();
        $this->db->run("UPDATE {$this->table} SET recovery_codes = ? WHERE id = ?", [self::hashAll($codes), $id]);
        return $codes;
    }

    /** @param array<string, mixed> $row */
    public static function codesLeft(array $row): int
    {
        return count(json_decode((string)($row['recovery_codes'] ?? '[]'), true) ?: []);
    }

    /** @return list<string> e.g. "k3j9d-x82mq" */
    public static function newRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = strtolower(Totp::base32Encode(random_bytes(7)));
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5, 5);
        }
        return $codes;
    }

    public static function hashRecovery(string $code): string
    {
        return hash('sha256', strtolower(str_replace([' ', '-'], '', trim($code))));
    }

    /** @param list<string> $codes */
    private static function hashAll(array $codes): string
    {
        return (string)json_encode(array_map(self::hashRecovery(...), $codes));
    }
}
