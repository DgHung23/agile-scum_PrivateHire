<?php
/**
 * Minimal test runner (no Composer needed on XAMPP).
 *   C:\xampp\php\php.exe tests\run.php            run every tests/Unit/*Test.php
 *   C:\xampp\php\php.exe tests\run.php Fare       run files whose name contains "Fare"
 *
 * A test file returns an array of name => closure. A closure fails by throwing.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/assert.php';

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/Unit/*Test.php');
sort($files);

$passed = 0;
$failed = 0;
foreach ($files as $file) {
    if ($filter !== '' && stripos(basename($file), $filter) === false) {
        continue;
    }
    $tests = require $file;
    echo basename($file, '.php') . "\n";
    foreach ($tests as $name => $test) {
        try {
            $test();
            $passed++;
            echo "  PASS  $name\n";
        } catch (Throwable $e) {
            $failed++;
            echo "  FAIL  $name\n        " . $e->getMessage() . "\n";
        }
    }
}
echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
