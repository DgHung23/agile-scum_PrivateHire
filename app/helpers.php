<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;

function config(string $key, $default = null)
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape output for HTML (against cross-site scripting, N4 / NFR-21). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base path of the app, so it works at / (php -S) or under an XAMPP alias such as /privatehire. */
function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    // dirname() returns "\" on Windows for a root script, so normalise the slashes.
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return $dir === '.' ? '' : $dir;
}

function url(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Money is held in whole pence everywhere (NFR-06); this formats it as pounds. */
function money(?int $pence): string
{
    if ($pence === null) {
        return '–';
    }
    $sign = $pence < 0 ? '−' : '';
    return $sign . '£' . number_format(abs($pence) / 100, 2);
}

function old(string $key, $default = '')
{
    $old = Session::get('_old', []);
    return $old[$key] ?? $default;
}

function error_for(string $key): string
{
    $errors = Session::get('_errors', []);
    return isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
}

function dt(?string $value, string $format = 'D j M Y, H:i'): string
{
    if (!$value) {
        return '–';
    }
    return (new DateTimeImmutable($value))->format($format);
}
