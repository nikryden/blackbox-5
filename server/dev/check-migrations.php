<?php
// Dev check: builds a v1 database from schema.sql in a scratch database, then upgrades it with the Migrator,
// twice (the second run must do nothing). Run in the dev stack (from server/dev):
//   docker compose exec -T web php /dev/stdin < check-migrations.php
declare(strict_types=1);

$private = $argv[1] ?? '/var/www/site/httpd.private/blackbox';
require $private . '/autoload.php';

use BlackBox\Server\Setup\Migrator;

$root = new PDO('mysql:host=db;charset=utf8mb4', 'root', 'root-dev', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS bb_migrate_check');
$root->exec('CREATE DATABASE bb_migrate_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = new PDO('mysql:host=db;dbname=bb_migrate_check;charset=utf8mb4', 'root', 'root-dev', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

foreach (Migrator::statements((string)file_get_contents($private . '/sql/schema.sql')) as $sql) {
    $pdo->exec($sql);
}
// Some v1 data that must survive.
$pdo->exec("INSERT INTO apps (id, name, public_key, status, created_at) VALUES ('11111111-1111-4111-8111-111111111111', 'Old PC', 'k', 'approved', NOW())");
$pdo->exec("INSERT INTO players (id, app_id, name, created_at, updated_at) VALUES ('22222222-2222-4222-8222-222222222222', '11111111-1111-4111-8111-111111111111', 'Ada', NOW(), NOW())");

$m = new Migrator($pdo, $private . '/sql');
echo 'before: ', $m->current(), ', pending: ', implode(', ', $m->pending()), "\n";
echo 'applied: ', implode(', ', $m->migrate()), "\n";
echo 'after: ', $m->current(), ' (latest ', $m->latest(), ")\n";
echo 'second run applied: [', implode(', ', $m->migrate()), "]\n";
echo 'players kept: ', $pdo->query('SELECT COUNT(*) FROM players')->fetchColumn(), "\n";
echo 'settings: ', json_encode($pdo->query('SELECT name, value FROM settings ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR)), "\n";
$root->exec('DROP DATABASE bb_migrate_check');
