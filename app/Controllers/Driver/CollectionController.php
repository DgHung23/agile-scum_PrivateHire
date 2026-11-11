<?php
declare(strict_types=1);

namespace App\Controllers\Driver;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Services\DriverCollection;

/** US-22 Record Payment Collected. */
final class CollectionController extends Controller
{
    public function store(string $id): void
    {
        $r = DriverCollection::record((int) $id, (int) Auth::staff()['driver_id'], (string) $this->input('method', ''), (string) $this->input('amount', ''));
        if (!$r['ok']) {
            $this->back("/driver/trips/$id", ['amount' => $r['message']], $_POST);
        }
        Session::flash('success', $r['message']);
        $this->redirect("/driver/trips/$id");
    }
}
