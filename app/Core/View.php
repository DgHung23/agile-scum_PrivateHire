<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /**
     * Render app/Views/{$view}.php inside a layout. Views contain no business logic (DoD S3).
     */
    public static function render(string $view, array $data = [], ?string $layout = 'layouts/customer'): string
    {
        $content = self::partial($view, $data);
        if ($layout === null) {
            return $content;
        }
        return self::partial($layout, array_merge($data, ['content' => $content]));
    }

    public static function partial(string $view, array $data = []): string
    {
        $file = APP_PATH . '/Views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
