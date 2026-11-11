<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Services\NoShowService;

/** US-31 Record No-show (Control Centre calls the customer first, H8). */
final class NoShowController extends Controller
{
    public function record(string $id): void
    {
        $reason = (string) $this->input('reason', 'Customer could not be reached');
        $r = (new NoShowService())->record((int) $id, Auth::staffId(), $reason);
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect('/control/live');
    }

    public function extend(string $id): void
    {
        $r = (new NoShowService())->extendWait((int) $id, Auth::staffId());
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect('/control/live');
    }
}
