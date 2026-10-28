<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Clock;
use App\Core\Controller;
use App\Services\DispatchQueue;

/** US-27 View Dispatch Queue. */
final class QueueController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        $now = Clock::now();
        $this->view('control/queue', [
            'title'   => 'Dispatch queue',
            'rows'    => DispatchQueue::waiting($now),
            'now'     => $now,
            'refresh' => 30,
        ]);
    }
}
