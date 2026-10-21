<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Validator;

final class Customer
{
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM customers WHERE customer_id = ? AND is_deleted = 0', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::one('SELECT * FROM customers WHERE email = ? AND is_deleted = 0', [strtolower(trim($email))]);
    }

    public static function findByMobile(string $mobile): ?array
    {
        $m = Validator::normaliseMobile($mobile);
        return $m ? Database::one('SELECT * FROM customers WHERE mobile = ? AND is_deleted = 0', [$m]) : null;
    }

    /** Log-in identifier may be an email or a mobile number (A5). */
    public static function findByLogin(string $login): ?array
    {
        return str_contains($login, '@') ? self::findByEmail($login) : self::findByMobile($login);
    }

    /** A profile created by Call Centre Staff has no password until it is activated (B3, B5). */
    public static function isActive(array $c): bool
    {
        return $c['password_hash'] !== null;
    }

    public static function create(array $data): int
    {
        return Database::insert('customers', $data + ['created_at' => Clock::sql()]);
    }
}
