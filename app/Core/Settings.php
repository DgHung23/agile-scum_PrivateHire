<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value prototype settings stored in app_settings (for example the simulated clock). */
final class Settings
{
    private static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (!array_key_exists($key, self::$cache)) {
            try {
                self::$cache[$key] = Database::value('SELECT setting_value FROM app_settings WHERE setting_key = ?', [$key]);
            } catch (\Throwable $e) {
                self::$cache[$key] = null;
            }
        }
        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        Database::query(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$key, $value]
        );
        self::$cache[$key] = $value;
    }

    public static function forget(string $key): void
    {
        Database::query('DELETE FROM app_settings WHERE setting_key = ?', [$key]);
        unset(self::$cache[$key]);
    }
}
