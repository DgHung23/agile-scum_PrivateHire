<?php
/** @var App\Core\Router $router */

use App\Controllers\HomeController;

// ---- Customer app (Visitor / Customer) -------------------------------------------------
$router->get('/', [HomeController::class, 'index']);
