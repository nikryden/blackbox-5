<?php
declare(strict_types=1);

namespace BlackBox\Server\Setup;

use PDO;

/**
 * Brings a database up to the current schema: sql/schema.sql is version 1, then
 * sql/migrations/NNN_name.sql in order. Each migration records itself in schema_version.
 * MariaDB commits DDL immediately, so migrations are written to be safe to re-run after a failure.
 */
final class Migrator
{
    public function __construct(private readonly PDO $pdo, private readonly string $sqlDir)
    {
    }

    /** The schema version of the database: 0 = empty, 1 = schema.sql without migrations. */
    public function current(): int
    {
        if ($this->tableExists('schema_version')) {
            return (int)$this->pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_version')->fetchColumn();
        }
        return $this->tableExists('apps') ? 1 : 0;
    }

    /** The newest version the code knows about. */
    public function latest(): int
    {
        $versions = array_keys($this->migrations());
        return $versions === [] ? 1 : max($versions);
    }

    /** @return array<int, string> version => file name, for the migrations not applied yet */
    public function pending(): array
    {
        $current = $this->current();
        return array_map('basename', array_filter($this->migrations(), fn(int $v) => $v > $current, ARRAY_FILTER_USE_KEY));
    }

    /**
     * Creates the base tables if the database is empty and applies every pending migration.
     * @return list<int> the versions applied
     */
    public function migrate(): array
    {
        if ($this->current() === 0) {
            $this->runFile($this->sqlDir . '/schema.sql');
        }
        $applied = [];
        foreach ($this->migrations() as $version => $file) {
            if ($version <= $this->current()) {
                continue;
            }
            $this->runFile($file);
            if ($this->current() < $version) {
                throw new \RuntimeException(basename($file) . ' did not record its version in schema_version.');
            }
            $applied[] = $version;
        }
        return $applied;
    }

    /** MariaDB 10.6+ or MySQL 8+ (from SELECT VERSION()). */
    public static function serverVersionOk(string $version): bool
    {
        if (!preg_match('/^(\d+)\.(\d+)/', $version, $m)) {
            return false;
        }
        [$major, $minor] = [(int)$m[1], (int)$m[2]];
        return stripos($version, 'mariadb') !== false ? ($major > 10 || ($major === 10 && $minor >= 6)) : $major >= 8;
    }

    /**
     * Splits an SQL file into statements: comment lines are dropped, statements end with ';' at a line end.
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql) ?: []), fn($s) => $s !== ''));
    }

    /** @return array<int, string> version => path, sorted */
    private function migrations(): array
    {
        $files = [];
        foreach (glob($this->sqlDir . '/migrations/*.sql') ?: [] as $path) {
            if (preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', basename($path), $m)) {
                $files[(int)$m[1]] = $path;
            }
        }
        ksort($files);
        return $files;
    }

    private function runFile(string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new \RuntimeException('Cannot read ' . basename($path));
        }
        foreach (self::statements($sql) as $statement) {
            try {
                $this->pdo->exec($statement);
            } catch (\PDOException $e) {
                if (!self::alreadyDone($e)) {
                    throw new \RuntimeException(basename($path) . ': ' . $e->getMessage() . "\nStatement: " . substr($statement, 0, 200), 0, $e);
                }
            }
        }
    }

    /**
     * Errors that mean a statement already ran (a migration that stopped half-way is run again):
     * duplicate column/key/constraint, or dropping one that is gone.
     */
    private static function alreadyDone(\PDOException $e): bool
    {
        $code = (int)($e->errorInfo[1] ?? 0);
        // 1060 duplicate column, 1061 duplicate key name, 1091 can't drop (doesn't exist),
        // 1826 duplicate foreign key, 1022 duplicate key (constraint), 1005 errno 121 (duplicate FK name)
        return in_array($code, [1060, 1061, 1091, 1826, 1022], true)
            || ($code === 1005 && str_contains($e->getMessage(), 'errno: 121'));
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $statement->execute([$table]);
        return (int)$statement->fetchColumn() > 0;
    }
}
