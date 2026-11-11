<?php
declare(strict_types=1);

namespace App\Adapters;

use App\Core\Database;
use DateTimeImmutable;

/**
 * Simulated GPS Despatch System. The real cabs would report their position; the prototype
 * moves each cab in a straight line from a start point to the pickup (En Route) and from the
 * pickup to the destination (On Board), using the times recorded by the driver.
 */
final class GpsService
{
    /** Where a cab starts its journey to the pickup: 3 miles north-west of the pickup. */
    private const START_OFFSET = [0.03, -0.04];

    /** @return array{lat:float, lng:float, label:string}|null */
    public static function position(array $b, DateTimeImmutable $now): ?array
    {
        $pickup = $b['pickup_place_id'] ? Database::one('SELECT lat, lng, name FROM places WHERE place_id = ?', [$b['pickup_place_id']]) : null;
        if (!$pickup) {
            return null;
        }
        $p = [(float) $pickup['lat'], (float) $pickup['lng']];
        switch ($b['status']) {
            case 'en_route':
                $from = [$p[0] + self::START_OFFSET[0], $p[1] + self::START_OFFSET[1]];
                $f = self::fraction($b['en_route_at'], $b['estimated_arrival_at'], $now);
                return self::point($from, $p, $f, sprintf('%d%% of the way to the pickup', (int) round($f * 100)));
            case 'arrived':
                return ['lat' => $p[0], 'lng' => $p[1], 'label' => 'At the pickup'];
            case 'on_board':
                $drop = $b['dropoff_place_id'] ? Database::one('SELECT lat, lng FROM places WHERE place_id = ?', [$b['dropoff_place_id']]) : null;
                if (!$drop) {
                    return ['lat' => $p[0], 'lng' => $p[1], 'label' => 'On the planned route'];
                }
                $end = (new DateTimeImmutable($b['boarded_at']))->modify('+' . (int) $b['duration_minutes'] . ' minutes')->format('Y-m-d H:i:s');
                $f = self::fraction($b['boarded_at'], $end, $now);
                return self::point($p, [(float) $drop['lat'], (float) $drop['lng']], $f, sprintf('%d%% of the way to the destination', (int) round($f * 100)));
        }
        return null;
    }

    private static function fraction(?string $from, ?string $to, DateTimeImmutable $now): float
    {
        if (!$from || !$to) {
            return 0.0;
        }
        $a = strtotime($from);
        $b = strtotime($to);
        return $b <= $a ? 1.0 : max(0.0, min(1.0, ($now->getTimestamp() - $a) / ($b - $a)));
    }

    private static function point(array $from, array $to, float $f, string $label): array
    {
        return [
            'lat'   => round($from[0] + ($to[0] - $from[0]) * $f, 5),
            'lng'   => round($from[1] + ($to[1] - $from[1]) * $f, 5),
            'label' => $label,
        ];
    }
}
