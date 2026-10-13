<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Who is logged in. Customers (customer app) and staff (staff app) use separate session keys,
 * so one browser can never mix the two apps' permissions.
 */
final class Auth
{
    public static function customerId(): ?int
    {
        $id = Session::get('customer_id');
        return $id ? (int) $id : null;
    }

    public static function customer(): ?array
    {
        $id = self::customerId();
        return $id ? Database::one('SELECT * FROM customers WHERE customer_id = ?', [$id]) : null;
    }

    /** @return array{staff_id:int, role:string, full_name:string, driver_id:?int}|null */
    public static function staff(): ?array
    {
        return Session::get('staff');
    }

    public static function staffId(): ?int
    {
        $s = self::staff();
        return $s ? (int) $s['staff_id'] : null;
    }
}
