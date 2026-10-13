<?php
/**
 * Application configuration.
 * Copy config.local.example.php to config.local.php to override values on your machine.
 */
$config = [
    'app_name' => 'PrivateHire Cars',
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'privatehire',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    // Session ends after 30 minutes without activity (N1, NFR-13).
    'session_timeout_minutes' => 30,
    // Shows the Dev tools menu (simulated inbox, clock, flight times). Turn off in production.
    'dev_tools' => true,
    'timezone' => 'Europe/London',
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
