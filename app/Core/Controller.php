<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    /** Layout used by this controller's pages. */
    protected string $layout = 'layouts/customer';

    protected function view(string $view, array $data = [], ?string $layout = null): void
    {
        echo View::render($view, $data, $layout ?? $this->layout);
        Session::forget('_errors');
        Session::forget('_old');
    }

    protected function redirect(string $path): void
    {
        header('Location: ' . url($path));
        exit;
    }

    /** Go back to a form with field errors and the old input kept (DoD S10). */
    protected function back(string $path, array $errors, array $old = []): void
    {
        unset($old['password'], $old['password_confirm'], $old['_csrf'], $old['card_number'], $old['card_cvv'], $old['card_expiry'], $old['cvv']);
        Session::set('_errors', $errors);
        Session::set('_old', $old);
        $this->redirect($path);
    }

    protected function input(string $key, $default = null)
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $value;
    }

    protected function notFound(): void
    {
        http_response_code(404);
        echo View::render('errors/404', [], $this->layout);
        exit;
    }
}
