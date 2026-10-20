<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Money;

/**
 * US-15 Calculate Fare. The only place where a price is worked out (NFR-04); everything is in
 * whole pence (NFR-06). The formula is fixed (E9); the figures come from the tariff.
 *
 *   D = first-tier rate x min(m, 10) + second-tier rate x max(m - 10, 0)            (E1)
 *   H = day rate x days (or half-day rate) + excess-mile rate x planned extra miles  (E4)
 *   B = (D or H) x cab factor                                                       (E5)
 *   S = B + airport / meet & greet / overnight fees (not multiplied)                (E2, E4, E5)
 *   P = max(minimum fare, S - 15% online - promo code) + later charges              (E6)
 */
final class FareCalculator
{
    public const SERVICES = [
        'standard'   => 'Local or long distance',
        'airport'    => 'Airport transfer',
        'hotel'      => 'Hotel transfer',
        'daily_hire' => 'Daily hire (car with driver)',
    ];

    public function __construct(private array $tariff)
    {
    }

    /** E1: tiered distance fare in pence. */
    public function distanceFare(float $miles): int
    {
        $t = $this->tariff;
        $first = min($miles, $t['first_tier_miles']);
        $rest = max($miles - $t['first_tier_miles'], 0);
        return (int) round($first * $t['first_tier_rate'] + $rest * $t['second_tier_rate']);
    }

    /** E1: under 10 miles is Local, 10 miles or more is Long distance. */
    public static function distanceService(float $miles): string
    {
        return $miles < 10 ? 'local' : 'long_distance';
    }

    public function factor(string $cabType): int
    {
        if (!isset($this->tariff['factors'][$cabType])) {
            throw new \InvalidArgumentException("Unknown cab type $cabType");
        }
        return $this->tariff['factors'][$cabType];
    }

    /** E4: miles already priced for a daily hire (the included miles). */
    public function includedMiles(float $days): int
    {
        return $days == 0.5
            ? $this->tariff['half_day_included_miles']
            : (int) round($days * $this->tariff['day_included_miles']);
    }

    /**
     * Price a trip.
     *
     * @param array{service:string, miles?:float, cab_type:string, online:bool, airport_pickup?:bool,
     *              meet_greet?:bool, promo?:int, hire_days?:float, planned_miles?:float, hire_type?:string} $trip
     * @return array{service_type:string, base_fare:int, surcharges:int, subtotal:int, online_discount:int,
     *               promo_discount:int, total:int, nights:int, lines:array<int,array{0:string,1:int}>}
     */
    public function quote(array $trip): array
    {
        $t = $this->tariff;
        $cab = $trip['cab_type'];
        $factor = $this->factor($cab);
        $lines = [];
        $surcharges = 0;
        $nights = 0;

        if ($trip['service'] === 'daily_hire') {
            $days = (float) $trip['hire_days'];
            $planned = (float) ($trip['planned_miles'] ?? 0);
            $hire = $days == 0.5 ? $t['half_day_rate'] : (int) round($days * $t['day_rate']);
            $extraMiles = max($planned - $this->includedMiles($days), 0);
            $raw = $hire + (int) round($extraMiles * $t['excess_mile_rate']);
            $base = Money::percent($raw, $factor);
            $serviceType = 'daily_hire';
            $label = $days == 0.5 ? 'Daily hire, half day (4 hours)' : sprintf('Daily hire, %s day%s', rtrim(rtrim(number_format($days, 1), '0'), '.'), $days > 1 ? 's' : '');
            if ($extraMiles > 0) {
                $label .= sprintf(', %s planned miles beyond the %d included', $this->num($extraMiles), $this->includedMiles($days));
            }
            $lines[] = [$label . $this->factorText($cab, $factor), $base];

            if (($trip['hire_type'] ?? 'london') === 'away' && $days >= 2) {
                $nights = (int) $days - 1;
                $overnight = $nights * $t['overnight_driver_fee'];
                $surcharges += $overnight;
                $lines[] = [sprintf("Driver's overnight allowance, %d night%s", $nights, $nights > 1 ? 's' : ''), $overnight];
            }
        } else {
            $miles = (float) $trip['miles'];
            $base = Money::percent($this->distanceFare($miles), $factor);
            $serviceType = $trip['service'] === 'standard' ? self::distanceService($miles) : $trip['service'];
            $lines[] = [sprintf('Distance fare, %s miles', $this->num($miles)) . $this->factorText($cab, $factor), $base];

            if ($trip['service'] === 'airport') {
                $surcharges += $t['airport_fee'];
                $lines[] = ['Airport fee', $t['airport_fee']];
                if (!empty($trip['meet_greet']) && !empty($trip['airport_pickup'])) {
                    $surcharges += $t['meet_greet_fee'];
                    $lines[] = ['Meet & greet', $t['meet_greet_fee']];
                }
            }
        }

        $subtotal = $base + $surcharges;
        $afterOnline = $trip['online'] ? Money::percent($subtotal, 100 - $t['online_discount_pct']) : $subtotal;
        $onlineDiscount = $subtotal - $afterOnline;
        if ($onlineDiscount > 0) {
            $lines[] = [sprintf('Online discount %d%%', $t['online_discount_pct']), -$onlineDiscount];
        }

        $promo = min((int) ($trip['promo'] ?? 0), $afterOnline);
        if ($promo > 0) {
            $lines[] = ['Promo code', -$promo];
        }
        $total = max($t['minimum_fare'], $afterOnline - $promo);
        if ($total > $afterOnline - $promo) {
            $lines[] = ['Minimum fare applies', $total - ($afterOnline - $promo)];
        }

        return [
            'service_type'    => $serviceType,
            'base_fare'       => $base,
            'surcharges'      => $surcharges,
            'subtotal'        => $subtotal,
            'online_discount' => $onlineDiscount,
            'promo_discount'  => $promo,
            'total'           => $total,
            'nights'          => $nights,
            'lines'           => $lines,
        ];
    }

    /**
     * E4 after the trip: actual miles above those already priced (the larger of the included and
     * the planned miles) cost the excess rate x factor; each started hour of overtime costs the
     * overtime rate x factor. These later charges are never discounted (E6).
     *
     * @return array{extra_miles:int, extra_miles_amount:int, overtime_amount:int}
     */
    public function dailyHireExtras(float $days, float $plannedMiles, float $actualMiles, int $overtimeHours, string $cabType): array
    {
        $factor = $this->factor($cabType);
        $priced = max($this->includedMiles($days), $plannedMiles);
        $extra = max($actualMiles - $priced, 0);
        return [
            'extra_miles'        => (int) ceil($extra),
            'extra_miles_amount' => Money::percent((int) round($extra * $this->tariff['excess_mile_rate']), $factor),
            'overtime_amount'    => Money::percent($overtimeHours * $this->tariff['overtime_hour_rate'], $factor),
        ];
    }

    private function factorText(string $cab, int $factor): string
    {
        return $factor === 100 ? '' : sprintf(' (%s x%s)', $cab === 'MPV' ? 'MPV' : ucfirst(strtolower($cab)), rtrim(rtrim(number_format($factor / 100, 2), '0'), '.'));
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1), '0'), '.');
    }
}
