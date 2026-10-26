<?php
declare(strict_types=1);

namespace App\Services;

/** A booking that cannot be made for a business reason (no cab left, payment declined). */
final class BookingRefused extends \RuntimeException
{
}
