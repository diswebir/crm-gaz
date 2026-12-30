<?php
declare(strict_types=1);

namespace App\Core;

use App\Support\Settings;

final class App
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function run(): void
    {
        $this->registerErrorHandlers();
        Session::start();

        // CSRF gate: every POST must carry a valid per-session token.
        if (Request::isPost()) {
            try {
                Csrf::check();
            } catch (\Throwable) {
                Response::html($this->errorPage(403, 'نشست منقضی شده', 'توکن امنیتی فرم معتبر نیست؛ صفحه را تازه‌سازی کنید و دوباره تلاش کنید.'), 403);
            }
        }

        $router = new Router();
        require $this->basePath . '/app/routes.php';

        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/') ?: '/';
        $pathNorm = trim($path, '/');

        $installed = $this->isInstalled();

        // FR-17: drain due bot jobs (no daemon; best-effort; never breaks the page)
        if ($installed) {
            try {
                \App\Support\Jobs::drain(2);
            } catch (\Throwable) {
                // queue failures must never affect the request
            }
        }

        $isSetup = $pathNorm === 'setup' || str_starts_with($pathNorm, 'setup/');
        if (!$installed && !$isSetup) {
            redirect('/setup');
        }
        if ($installed && $isSetup && !Config::resetSetup()) {
            Response::html($this->errorPage(403, 'ویزارد نصب قفل است', 'نصب قبلاً انجام شده است. برای بازنشانی، خط SetEnv CRM_SETUP_RESET 1 به .htaccess اضافه کنید.'), 403);
        }

        try {
            $resolved = $router->resolve(Request::method(), $uri);
            [$handler, $params] = [$resolved['handler'], $resolved['params']];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                (new $class())->{$method}(...array_values($params));
                return;
            }
            \call_user_func($handler, ...array_values($params));
        } catch (HttpException $e) {
            $status = $e->status >= 400 && $e->status < 600 ? $e->status : 500;
            Response::html($this->errorPage($status, ...$this->errorTexts($status)), $status);
        }
    }

    private function isInstalled(): bool
    {
        if (!Config::installed()) {
            return false;
        }
        $lock = $this->basePath . '/storage/installed.lock';
        return is_file($lock) && (string)Settings::get('wizard_completed', '0') === '1';
    }

    /** @return array{0:string,1:string} */
    private function errorTexts(int $status): array
    {
        return match ($status) {
            403 => ['دسترسی ندارید', 'شما اجازهٔ دسترسی به این بخش را ندارید.'],
            404 => ['صفحه یافت نشد', 'آدرس وارد شده وجود ندارد یا جابه‌جا شده است.'],
            405 => ['روش نامعتبر', 'این عملیات با این روش پشتیبانی نمی‌شود.'],
            default => ['خطای سرور', 'خطای غیرمنتظره‌ای رخ داد؛ لطفاً کمی بعد دوباره تلاش کنید.'],
        };
    }

    private function registerErrorHandlers(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        set_exception_handler(function (\Throwable $e): void {
            $this->logThrowable($e);
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $debug = (bool)Config::get('app.debug', false);
            $detail = $debug ? ($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()) : '';
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            echo $this->errorPage(500, 'خطای سرور', 'مشکلی در پردازش درخواست رخ داد. اگر مشکل ادامه داشت با مدیریت سیستم تماس بگیرید.', $detail);
            exit;
        });
    }

    private function logThrowable(\Throwable $e): void
    {
        $dir = $this->basePath . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = json_encode([
            'ts' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('c'),
            'level' => 'error',
            'type' => $e::class,
            'msg' => $e->getMessage(),
            'file' => basename($e->getFile()) . ':' . $e->getLine(),
            'user_id' => Session::get('user_id'),
            'ip' => Request::ip(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
    }

    private function errorPage(int $status, string $title, string $body, string $debugDetail = ''): string
    {
        $s = (int)$status;
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $b = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');
        $d = $debugDetail !== '' ? '<pre style="direction:ltr;text-align:left;background:#0001;padding:10px;border-radius:8px;overflow:auto;font-size:12px">' . htmlspecialchars($debugDetail, ENT_QUOTES, 'UTF-8') . '</pre>' : '';
        $home = htmlspecialchars(url('/'), ENT_QUOTES, 'UTF-8');
        return <<<HTML
<!DOCTYPE html><html lang="fa-IR" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$s} — {$t}</title>
<style>
body{font-family:Tahoma,Vazirmatn,sans-serif;background:#f6f5f1;color:#222;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
.box{background:#fff;border:1px solid #e2e0da;border-radius:16px;padding:32px 40px;max-width:560px;text-align:center;box-shadow:0 10px 30px #0001}
.code{font-size:56px;font-weight:800;color:#b3540a;margin:0}
h1{font-size:20px;margin:8px 0}p{color:#555;line-height:2}
a.btn{display:inline-block;margin-top:12px;background:#b3540a;color:#fff;padding:10px 22px;border-radius:10px;text-decoration:none}
</style></head><body><div class="box">
<div class="code">{$s}</div><h1>{$t}</h1><p>{$b}</p>{$d}
<a class="btn" href="{$home}">بازگشت به خانه</a>
</div></body></html>
HTML;
    }
}
