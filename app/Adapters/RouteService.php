<?php
declare(strict_types=1);

namespace App\Adapters;

use App\Core\Database;

/**
 * Route distance adapter (E8). The customer never types the miles: the system works them out.
 * The prototype uses stored routes for the worked examples, otherwise the straight-line distance
 * between the two places x 1.3 for roads, rounded to 0.1 mile. A real routing service can
 * replace this class later.
 */
final class RouteService
{
    public const ROAD_FACTOR = 1.3;

    public static function places(): array
    {
        return Database::all('SELECT * FROM places ORDER BY place_type = "general" DESC, name');
    }

    public static function place(int $id): ?array
    {
        return Database::one('SELECT * FROM places WHERE place_id = ?', [$id]);
    }

    public static function miles(int $fromId, int $toId): float
    {
        if ($fromId === $toId) {
            return 0.0;
        }
        $fixed = Database::value('SELECT miles FROM routes WHERE from_place_id = ? AND to_place_id = ?', [$fromId, $toId]);
        if ($fixed !== null) {
            return (float) $fixed;
        }
        $a = self::place($fromId);
        $b = self::place($toId);
        if (!$a || !$b) {
            throw new \InvalidArgumentException('Unknown place');
        }
        return round(self::haversineMiles((float) $a['lat'], (float) $a['lng'], (float) $b['lat'], (float) $b['lng']) * self::ROAD_FACTOR, 1);
    }

    /** Miles along a route through several places in order. */
    public static function routeMiles(array $placeIds): float
    {
        $total = 0.0;
        for ($i = 1; $i < count($placeIds); $i++) {
            $total += self::miles((int) $placeIds[$i - 1], (int) $placeIds[$i]);
        }
        return round($total, 1);
    }

    private static function haversineMiles(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 3958.8;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($h)));
    }
}
