<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

// PSR-4 style autoloader for the App\ namespace (no Composer needed on XAMPP).
spl_autoload_register(function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$GLOBALS['config'] = require BASE_PATH . '/config/config.php';
date_default_timezone_set($GLOBALS['config']['timezone']);

require APP_PATH . '/helpers.php';
require APP_PATH . '/events.php';
