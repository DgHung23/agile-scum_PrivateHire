<?php
/** @var App\Core\Router $router */

use App\Controllers\HomeController;

// ---- Customer app (Visitor / Customer) -------------------------------------------------
$router->get('/', [HomeController::class, 'index']);
$router->get('/quote', [App\Controllers\QuoteController::class, 'form']);
$router->post('/quote', [App\Controllers\QuoteController::class, 'submit']);
$router->get('/quote/result', [App\Controllers\QuoteController::class, 'result']);

// ---- Dev tools (prototype only) --------------------------------------------------------
$router->get('/dev', [App\Controllers\DevController::class, 'index']);
$router->post('/dev/clock', [App\Controllers\DevController::class, 'setClock']);
