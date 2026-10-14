<?php
/**
 * Creates the database, runs every schema file, then every seed file, in name order.
 *
 *   C:\xampp\php\php.exe database\install.php          (create if missing)
 *   C:\xampp\php\php.exe database\install.php --fresh  (drop and rebuild with demo data)
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$db = config('db');
$fresh = in_array('--fresh', $argv ?? [], true);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], $db['port'], $db['charset']),
    $db['user'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$name = $db['name'];
if ($fresh) {
    $pdo->exec("DROP DATABASE IF EXISTS `$name`");
}
$exists = $pdo->query("SHOW DATABASES LIKE " . $pdo->quote($name))->fetchColumn();
if ($exists) {
    echo "Database `$name` already exists. Use --fresh to rebuild it.\n";
    exit(0);
}
$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$name`");

foreach (['schema', 'seed'] as $dir) {
    $files = glob(__DIR__ . "/$dir/*.sql");
    sort($files);
    foreach ($files as $file) {
        $sql = file_get_contents($file);
        foreach (split_sql($sql) as $statement) {
            $pdo->exec($statement);
        }
        echo "  ran $dir/" . basename($file) . "\n";
    }
}
echo "Database `$name` is ready.\n";

/** Split a SQL file on semicolons at the end of a line, ignoring comment lines. */
function split_sql(string $sql): array
{
    $lines = array_filter(explode("\n", str_replace("\r", '', $sql)), fn ($l) => !preg_match('/^\s*--/', $l));
    $parts = preg_split('/;\s*$/m', implode("\n", $lines));
    return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
}
