<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small router. Each route may declare who can open it; the check runs on the server for
 * every request, so typing another role's address never bypasses it (N5, NFR-01, DoD S5).
 */
final class Router
{
    private array $routes = [];

    /** @param array $opts ['auth' => 'customer'] or ['roles' => ['control', ...]] */
    public function get(string $path, array $handler, array $opts = []): void
    {
        $this->add('GET', $path, $handler, $opts);
    }

    public function post(string $path, array $handler, array $opts = []): void
    {
        $this->add('POST', $path, $handler, $opts);
    }

    private function add(string $method, string $path, array $handler, array $opts): void
    {
        $pattern = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[^/]+)', rtrim($path, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'pattern', 'handler', 'opts');
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = base_path();
        if ($base !== '' && strncmp($path, $base, strlen($base)) === 0) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim(str_replace('/index.php', '', $path), '/');

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method || !preg_match($route['pattern'], $path, $m)) {
                continue;
            }
            if ($method === 'POST' && !Csrf::check($_POST['_csrf'] ?? null)) {
                http_response_code(419);
                echo View::render('errors/message', ['title' => 'Page expired', 'message' => 'The form expired. Please go back, reload the page and try again.']);
                return;
            }
            if (!$this->authorised($route['opts'])) {
                return;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            [$class, $action] = $route['handler'];
            (new $class())->$action(...array_values($params));
            return;
        }

        http_response_code(404);
        echo View::render('errors/404');
    }

    private function authorised(array $opts): bool
    {
        if (($opts['auth'] ?? null) === 'customer' && !Auth::customerId()) {
            Session::set('_intended', $_SERVER['REQUEST_URI'] ?? '/');
            Session::flash('info', 'Please log in to continue.');
            header('Location: ' . url('/login'));
            return false;
        }
        if (isset($opts['roles'])) {
            $staff = Auth::staff();
            if (!$staff) {
                header('Location: ' . url('/staff/login'));
                return false;
            }
            if (!in_array($staff['role'], $opts['roles'], true)) {
                http_response_code(403);
                echo View::render('errors/message', [
                    'title' => 'Access refused',
                    'message' => 'Your role cannot open this page.',
                ], 'layouts/staff');
                return false;
            }
        }
        return true;
    }
}
