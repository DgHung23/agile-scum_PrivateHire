<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\RouteService;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Services\QuoteService;

/** US-11 Get Fare Quote: works without logging in (C7). */
final class QuoteController extends Controller
{
    public function form(): void
    {
        $this->view('customer/quote_form', [
            'title'  => 'Get a fixed-price quote',
            'places' => RouteService::places(),
            'types'  => Database::all('SELECT * FROM vehicle_types ORDER BY seats'),
            'draft'  => Session::get('draft'),
            'action' => '/quote',
        ]);
    }

    public function submit(): void
    {
        $result = (new QuoteService())->build($_POST, true, Clock::now());
        if ($result['errors']) {
            $this->back('/quote', $result['errors'], $_POST);
        }
        Session::set('draft', $result['draft'] + ['form' => $this->formInput()]);
        Session::set('draft_check', ['availability' => $result['availability'], 'alternatives' => $result['alternatives']]);
        $this->redirect('/quote/result');
    }

    public function result(): void
    {
        $draft = Session::get('draft');
        if (!$draft) {
            $this->redirect('/quote');
        }
        $check = Session::get('draft_check', []);
        $this->view('customer/quote_result', [
            'title'        => 'Your quote',
            'draft'        => $draft,
            'availability' => $check['availability'] ?? null,
            'alternatives' => $check['alternatives'] ?? null,
        ]);
    }

    /** Keep the form values so "Change journey" refills the form. */
    private function formInput(): array
    {
        $in = $_POST;
        unset($in['_csrf']);
        return $in;
    }
}
