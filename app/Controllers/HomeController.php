<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Tariff;

final class HomeController extends Controller
{
    /** Photo credits for the landing page (stand-in photographs from Wikimedia Commons). */
    private const CREDITS = [
        ['Mam16600 for Tripyana', 'CC BY 4.0', 'https://commons.wikimedia.org/wiki/File:Rear_cabin_of_a_Mercedes-Benz_V-Class_chauffeur_van,_Belgravia,_London_(Tripyana).jpg'],
        ['Familydestinationsguide.com', 'CC BY 2.0', 'https://commons.wikimedia.org/wiki/File:Packing_Suitcase_in_Car_Boot_for_a_Holiday.jpg'],
        ['Thomas Kelley', 'CC0', 'https://commons.wikimedia.org/wiki/File:Westminster_Bridge_seen_from_the_south_2016-unsplash.jpg'],
        ['Yinan Chen', 'public domain', 'https://commons.wikimedia.org/wiki/File:Gfp-back-seats-kia-optima.jpg'],
        ['Jamie Street', 'CC0', 'https://commons.wikimedia.org/wiki/File:Jamie_Street_2016-05-20_(Unsplash_h6mj_9bCvBk).jpg'],
        ['Courtney Recker', 'CC0', 'https://commons.wikimedia.org/wiki/File:Tuning_the_car_radio_(Unsplash).jpg'],
        ['Luis Llerena', 'CC0', 'https://commons.wikimedia.org/wiki/File:London_Light_Trails.jpg'],
    ];

    public function index(): void
    {
        $this->view('home', [
            'title'       => 'Fixed-price minicabs in London',
            'description' => 'Fixed-price minicabs and airport transfers across London since 2012. See the price before you book and save 15% online.',
            'landing'     => true,
            'tariff'      => Tariff::current(),
            'credits'     => '<a href="' . e(url('/credits')) . '">Photographs via Wikimedia Commons</a>',
            'closing'     => 'partials/home_close',
            'head'        => '<link rel="stylesheet" href="' . e(asset('css/home.css')) . '">'
                . '<meta property="og:title" content="PrivateHire Cars: fixed-price minicabs in London">'
                . '<meta property="og:description" content="See the price before you book and save 15% online.">'
                . '<meta property="og:image" content="' . e(asset('img/home/cabin-1280.webp')) . '">'
                . '<meta name="page-type" content="service"><meta name="site-kind" content="other">',
        ]);
    }

    /** The photographers and licences of the landing page photographs. */
    public function credits(): void
    {
        $this->view('credits', ['title' => 'Photo credits', 'photos' => self::CREDITS]);
    }
}
