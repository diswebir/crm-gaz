<?php
declare(strict_types=1);

namespace App\Core;

use App\Support\Jalali;
use App\Support\Clock;
use App\Support\Settings;
use App\Core\Auth;

/**
 * Minimal server-side view engine: PHP templates wrapped in layouts.
 * Views live in resources/views/<name>.php and are never reachable directly.
 */
final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'layouts/app', int $status = 200): never
    {
        $content = self::partial($view, $data);
        if ($layout === null) {
            Response::html($content, $status);
        }
        $html = self::partial($layout, array_merge($data, ['content' => $content]));
        Response::html($html, $status);
    }

    public static function partial(string $view, array $data = []): string
    {
        $file = Config::basePath() . '/resources/views/' . str_replace('.', '/', $view) . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('view_not_found: ' . $view);
        }
        extract($data, EXTR_SKIP);
        // Frequently used globals for views.
        $currentUser = Auth::user();
        $flashSuccess = \App\Core\Session::flash('success');
        $flashError = \App\Core\Session::flash('error');
        $settings = Settings::all();
        $appName = $settings['brand_name'] ?? (Config::get('app.name') ?: 'CRM گز');
        $currencyUnit = $settings['currency'] ?? 'TOMAN';
        ob_start();
        require $file;
        return (string)ob_get_clean();
    }
}
