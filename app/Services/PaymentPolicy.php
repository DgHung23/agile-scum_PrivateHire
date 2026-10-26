<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Which payment options a customer may choose for a new online booking.
 * Pay the driver (US-19) is the option available in this release.
 */
final class PaymentPolicy
{
    /** @return array{options:list<string>, message:string} */
    public static function forCustomer(int $customerId): array
    {
        return ['options' => ['pay_driver'], 'message' => ''];
    }
}
