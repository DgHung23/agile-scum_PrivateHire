<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

/** N1: after 5 wrong passwords the account is locked for 15 minutes. */
final class LoginThrottle
{
    public const MAX_FAILURES = 5;
    public const LOCK_MINUTES = 15;

    public static function isLocked(array $row): bool
    {
        return $row['locked_until'] !== null && $row['locked_until'] > Clock::sql();
    }

    /** Count a wrong password; returns true when the account has just been locked. */
    public static function fail(string $table, string $key, int $id): bool
    {
        Database::query("UPDATE $table SET failed_login_count = failed_login_count + 1 WHERE $key = ?", [$id]);
        $count = (int) Database::value("SELECT failed_login_count FROM $table WHERE $key = ?", [$id]);
        if ($count >= self::MAX_FAILURES) {
            Database::query(
                "UPDATE $table SET failed_login_count = 0, locked_until = ? WHERE $key = ?",
                [Clock::now()->modify('+' . self::LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $id]
            );
            return true;
        }
        return false;
    }

    public static function succeed(string $table, string $key, int $id): void
    {
        Database::query("UPDATE $table SET failed_login_count = 0, locked_until = NULL WHERE $key = ?", [$id]);
    }
}
