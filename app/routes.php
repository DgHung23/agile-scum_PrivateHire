<?php
/** @var App\Core\Router $router */

use App\Controllers\HomeController;

// ---- Customer app (Visitor / Customer) -------------------------------------------------
$router->get('/', [HomeController::class, 'index']);

// ---- Dev tools (prototype only) --------------------------------------------------------
$router->get('/dev', [App\Controllers\DevController::class, 'index']);
$router->post('/dev/clock', [App\Controllers\DevController::class, 'setClock']);
