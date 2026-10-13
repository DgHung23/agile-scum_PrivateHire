<?php
declare(strict_types=1);

namespace App\Core;

/** Cross-site request forgery token carried by every form (N4 / NFR-21). */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!$token) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf', $token);
        }
        return $token;
    }

    public static function check(?string $token): bool
    {
        $expected = Session::get('_csrf');
        return is_string($token) && is_string($expected) && hash_equals($expected, $token);
    }
}
