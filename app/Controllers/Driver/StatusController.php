<?php
declare(strict_types=1);

namespace App\Controllers\Driver;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Services\TripStatusService;

/** US-33 Update Trip Status: the driver's status buttons. */
final class StatusController extends Controller
{
    protected string $layout = 'layouts/driver';

    public function update(string $id): void
    {
        $to = (string) $this->input('to', '');
        $input = [];
        if ($to === 'completed' && $this->input('actual_miles') !== null) {
            $miles = $this->input('actual_miles');
            if (!is_numeric($miles) || (float) $miles < 0 || (float) $miles > 1500) {
                $this->back("/driver/trips/$id", ['actual_miles' => 'Enter the miles driven today from the odometer.']);
            }
            $input['actual_miles'] = (float) $miles;
        }
        $r = (new TripStatusService())->advance((int) $id, (int) Auth::staff()['driver_id'], $to, $input);
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect("/driver/trips/$id");
    }
}
