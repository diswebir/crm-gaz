<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\ValidationException;
use Throwable;

/**
 * Minimal service container and HTTP kernel.
 */
final class App
{
    private static ?self $instance = null;

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, callable(self): mixed> */
    private array $factories = [];

    /** @var array<int, mixed> */
    private array $globalMiddleware = [];

    /** @var (callable(int, string, Request): Response)|null */
    private $errorRenderer = null;

    public function __construct(
        private readonly Config $config,
        private readonly Router $router
    ) {
        self::$instance = $this;
        $this->instance(self::class, $this);
        $this->instance(Config::class, $config);
        $this->instance(Router::class, $router);
    }

    public static function getInstance(): ?self
    {
        return self::$instance;
    }

    public static function setInstance(?self $app): void
    {
        self::$instance = $app;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function instance(string $id, mixed $value): void
    {
        $this->instances[$id] = $value;
    }

    /** @param callable(self): mixed $factory */
    public function singleton(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances) || array_key_exists($id, $this->factories);
    }

    public function make(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (array_key_exists($id, $this->factories)) {
            $this->instances[$id] = ($this->factories[$id])($this);
            return $this->instances[$id];
        }
        if (class_exists($id)) {
            return new $id();
        }
        throw new \RuntimeException("Service not registered: {$id}");
    }

    public function addMiddleware(mixed $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    /** @param callable(int, string, Request): Response $renderer */
    public function setErrorRenderer(callable $renderer): void
    {
        $this->errorRenderer = $renderer;
    }

    public function handle(Request $request): Response
    {
        $this->instance(Request::class, $request);

        try {
            return $this->router->dispatch(
                $request,
                $this->globalMiddleware,
                fn(mixed $entry): mixed => is_string($entry) ? $this->make($entry) : $entry
            );
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return Response::apiError('VALIDATION_ERROR', $e->getMessage(), 422, $e->errors());
            }
            if ($this->has(Session::class)) {
                /** @var Session $session */
                $session = $this->make(Session::class);
                $session->flashErrors($e->errors());
                $session->flashInput($request->post());
                $session->flash('error', $e->getMessage());
            }
            $back = $request->referer('/');
            $prefix = $request->basePath();
            return Response::redirect($prefix . $back, 302);
        } catch (HttpException $e) {
            $status = $e->statusCode();
            $message = $e->getMessage() !== '' ? $e->getMessage() : $this->defaultStatusMessage($status);
            $response = $this->renderError($status, $message, $e->errorCode(), $request);
            foreach ($e->headers() as $k => $v) {
                $response = $response->withHeader($k, $v);
            }
            return $response;
        } catch (Throwable $e) {
            if ($this->has(Logger::class)) {
                /** @var Logger $logger */
                $logger = $this->make(Logger::class);
                $logger->error($e->getMessage(), [
                    'exception' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            }

            $debug = (bool) $this->config->get('app.debug', false);
            $message = $debug
                ? $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
                : 'خطای داخلی سرور رخ داد. لطفاً دقایقی دیگر دوباره تلاش کنید.';

            return $this->renderError(500, $message, 'SERVER_ERROR', $request);
        }
    }

    public function run(): void
    {
        $basePath = $this->config->basePath();
        $request = Request::capture($basePath);

        if ($this->has(Session::class)) {
            /** @var Session $session */
            $session = $this->make(Session::class);
            $session->start($request->isHttps(), $basePath === '' ? '/' : $basePath);
        }

        $response = $this->handle($request);
        $response->send();
    }

    private function renderError(int $status, string $message, string $code, Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::apiError($code, $message, $status);
        }
        if ($this->errorRenderer !== null) {
            return ($this->errorRenderer)($status, $message, $request);
        }
        $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = sprintf(
            '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>خطای %d</title></head>'
            . '<body style="font-family:tahoma,sans-serif;text-align:center;padding:4rem;background:#f8fafc;color:#0f172a">'
            . '<h1>خطای %d</h1><p>%s</p></body></html>',
            $status,
            $status,
            $safeMsg
        );
        return Response::html($html, $status);
    }

    private function defaultStatusMessage(int $status): string
    {
        return match ($status) {
            401 => 'لطفاً ابتدا وارد حساب کاربری خود شوید.',
            403 => 'شما مجوز دسترسی به این بخش را ندارید.',
            404 => 'صفحه یا مورد درخواستی یافت نشد.',
            405 => 'متد درخواست مجاز نیست.',
            419 => 'نشست شما منقضی شده است. لطفاً صفحه را بازآوری کرده و دوباره تلاش کنید.',
            429 => 'تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً کمی صبر کنید.',
            default => 'خطایی در پردازش درخواست رخ داد.',
        };
    }
}
