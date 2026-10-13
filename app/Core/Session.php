<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('phsess');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
        session_start();

        // End the session after 30 minutes without activity (N1, NFR-13).
        $timeout = (int) config('session_timeout_minutes', 30) * 60;
        $last = $_SESSION['_last_activity'] ?? null;
        if ($last !== null && time() - $last > $timeout) {
            $draft = $_SESSION['draft'] ?? null;
            session_unset();
            session_regenerate_id(true);
            if ($draft) {
                $_SESSION['draft'] = $draft;
            }
            $_SESSION['_flash']['info'] = 'You were logged out after 30 minutes without activity.';
        }
        $_SESSION['_last_activity'] = time();
    }

    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    /** Read and clear the flash messages. */
    public static function takeFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flash;
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }
}
