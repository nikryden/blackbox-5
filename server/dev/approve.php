<?php
// Development helper: approve an app directly in the local database.
//   php server/dev/approve.php <appId>
declare(strict_types=1);

$config = require (getenv('BLACKBOX_CONFIG') ?: __DIR__ . '/config.local.php');
if (empty($config['debug'])) {
    fwrite(STDERR, "Refusing: not a development config.\n");
    exit(1);
}
$appId = strtolower($argv[1] ?? '');
if (!preg_match('/^[0-9a-f-]{36}$/', $appId)) {
    fwrite(STDERR, "Usage: php approve.php <appId>\n");
    exit(1);
}
$pdo = new PDO($config['db']['dsn'], $config['db']['user'], $config['db']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$statement = $pdo->prepare("UPDATE apps SET status = 'approved', decided_at = UTC_TIMESTAMP(3), decided_by = 'dev' WHERE id = ?");
$statement->execute([$appId]);
echo $statement->rowCount() === 1 ? "approved\n" : "not found\n";
