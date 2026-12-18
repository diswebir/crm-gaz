<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Digits;
use App\Core\Jalali;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        $app = App::getInstance();
        if ($app === null) {
            return $default;
        }
        return $app->config()->get($key, $default);
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        $app = App::getInstance();
        $base = '';
        if ($app !== null) {
            if ($app->has(Request::class)) {
                /** @var Request $req */
                $req = $app->make(Request::class);
                $base = $req->basePath();
            } else {
                $base = $app->config()->basePath();
            }
        }
        $normalized = '/' . ltrim($path, '/');
        return $base . $normalized;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $clean = ltrim($path, '/');
        $full = url('/assets/' . $clean);
        $app = App::getInstance();
        if ($app !== null) {
            $disk = $app->config()->rootPath() . '/assets/' . $clean;
            if (is_file($disk)) {
                $full .= '?v=' . filemtime($disk);
            }
        }
        return $full;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        $app = App::getInstance();
        if ($app === null || !$app->has(Csrf::class)) {
            return '';
        }
        /** @var Csrf $csrf */
        $csrf = $app->make(Csrf::class);
        return $csrf->token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $app = App::getInstance();
        if ($app === null || !$app->has(Csrf::class)) {
            return '';
        }
        /** @var Csrf $csrf */
        $csrf = $app->make(Csrf::class);
        return $csrf->field();
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): string
    {
        $app = App::getInstance();
        if ($app === null || !$app->has(Session::class)) {
            return (string) $default;
        }
        /** @var Session $session */
        $session = $app->make(Session::class);
        $val = $session->old($key, $default);
        return is_scalar($val) ? (string) $val : (string) $default;
    }
}

if (!function_exists('now_utc')) {
    function now_utc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('fa')) {
    function fa(string|int|float|null $value): string
    {
        return Digits::toPersian((string) ($value ?? ''));
    }
}

if (!function_exists('jdate')) {
    function jdate(?string $utcDateTime, string $format = 'Y/m/d', bool $persianDigits = true): string
    {
        return Jalali::format($utcDateTime, $format, 'Asia/Tehran', $persianDigits);
    }
}

if (!function_exists('money')) {
    function money(int|float|string $amount, string $currencyCode = 'IRT', bool $withUnit = true, bool $persianDigits = true): string
    {
        return Money::format($amount, $currencyCode, $withUnit, $persianDigits);
    }
}

if (!function_exists('icon')) {
    function icon(string $name, string $class = 'w-5 h-5'): string
    {
        require_once __DIR__ . '/Views/partials/icons.php';
        return crm_render_icon($name, $class);
    }
}

if (!function_exists('field_error')) {
    function field_error(string $field, ?array $errors = null): string
    {
        if ($errors === null) {
            $app = App::getInstance();
            if ($app !== null && $app->has(Session::class)) {
                /** @var Session $session */
                $session = $app->make(Session::class);
                $errors = $session->errors();
            } else {
                $errors = [];
            }
        }
        $msg = $errors[$field][0] ?? null;
        if (!is_string($msg) || $msg === '') {
            return '';
        }
        return '<p class="field-error">' . e($msg) . '</p>';
    }
}

if (!function_exists('has_error')) {
    function has_error(string $field, ?array $errors = null): bool
    {
        if ($errors === null) {
            $app = App::getInstance();
            $errors = ($app !== null && $app->has(Session::class)) ? $app->make(Session::class)->errors() : [];
        }
        return !empty($errors[$field]);
    }
}

if (!function_exists('view')) {
    /** @param array<string, mixed> $data */
    function view(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $app = App::getInstance();
        if ($app === null || !$app->has(View::class)) {
            $renderer = new View(__DIR__ . '/Views');
            return $renderer->render($template, $data, $layout);
        }
        /** @var View $renderer */
        $renderer = $app->make(View::class);
        return $renderer->render($template, $data, $layout);
    }
}
