<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;
use App\Middleware\MiddlewareInterface;

/**
 * Compact HTTP router supporting {param} placeholders, groups, and middleware pipelines.
 */
final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:mixed, middleware:array<int, mixed>}> */
    private array $routes = [];

    private string $groupPrefix = '';

    /** @var array<int, mixed> */
    private array $groupMiddleware = [];

    /** @param array<int, mixed> $middleware */
    public function add(string $method, string $pattern, mixed $handler, array $middleware = []): void
    {
        $full = $this->normalizePattern($this->groupPrefix . '/' . ltrim($pattern, '/'));
        $regex = $this->compileRegex($full);

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $full,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /** @param array<int, mixed> $middleware */
    public function get(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /** @param array<int, mixed> $middleware */
    public function post(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /** @param array<int, mixed> $middleware */
    public function put(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    /** @param array<int, mixed> $middleware */
    public function patch(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middleware);
    }

    /** @param array<int, mixed> $middleware */
    public function delete(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    /**
     * @param array<int, mixed> $middleware
     * @param callable(Router): void $callback
     */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $prevPrefix = $this->groupPrefix;
        $prevMiddleware = $this->groupMiddleware;

        $this->groupPrefix = $this->normalizePattern($prevPrefix . '/' . ltrim($prefix, '/'));
        if ($this->groupPrefix === '/') {
            $this->groupPrefix = '';
        }
        $this->groupMiddleware = array_merge($prevMiddleware, $middleware);

        try {
            $callback($this);
        } finally {
            $this->groupPrefix = $prevPrefix;
            $this->groupMiddleware = $prevMiddleware;
        }
    }

    /**
     * @param array<int, mixed> $globalMiddleware
     * @param callable(mixed): mixed $resolver
     */
    public function dispatch(Request $request, array $globalMiddleware = [], ?callable $resolver = null): Response
    {
        $resolve = $resolver ?? static fn(mixed $item): mixed => is_string($item) && class_exists($item) ? new $item() : $item;

        $core = function (Request $req) use ($resolve): Response {
            $method = $req->method();
            $path = $req->path();
            $allowedMethods = [];

            foreach ($this->routes as $route) {
                if (preg_match($route['regex'], $path, $matches) !== 1) {
                    continue;
                }

                $routeMethod = $route['method'];
                if ($routeMethod !== $method && !($method === 'HEAD' && $routeMethod === 'GET')) {
                    $allowedMethods[] = $routeMethod;
                    continue;
                }

                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = $value;
                    }
                }
                $matchedReq = $req->withRouteParams($params);

                $destination = function (Request $finalReq) use ($route, $resolve): Response {
                    return $this->invokeHandler($route['handler'], $finalReq, $resolve);
                };

                return $this->runPipeline($route['middleware'], $matchedReq, $destination, $resolve);
            }

            if ($allowedMethods !== []) {
                $allowed = implode(', ', array_unique($allowedMethods));
                throw new HttpException(405, 'متد درخواست مجاز نیست.', 'METHOD_NOT_ALLOWED', ['Allow' => $allowed]);
            }

            throw new NotFoundException('صفحه یا مورد درخواستی یافت نشد.');
        };

        return $this->runPipeline($globalMiddleware, $request, $core, $resolve);
    }

    /**
     * @param array<int, mixed> $middleware
     * @param callable(Request): Response $destination
     * @param callable(mixed): mixed $resolve
     */
    private function runPipeline(array $middleware, Request $request, callable $destination, callable $resolve): Response
    {
        $next = $destination;
        for ($i = count($middleware) - 1; $i >= 0; $i--) {
            $entry = $middleware[$i];
            $currentNext = $next;
            $next = static function (Request $req) use ($entry, $currentNext, $resolve): Response {
                $resolved = is_object($entry) && $entry instanceof \Closure ? $entry : $resolve($entry);
                if ($resolved instanceof MiddlewareInterface) {
                    return $resolved->handle($req, $currentNext);
                }
                if (is_callable($resolved)) {
                    return $resolved($req, $currentNext);
                }
                throw new \RuntimeException('Invalid middleware definition.');
            };
        }

        return $next($request);
    }

    /** @param callable(mixed): mixed $resolve */
    private function invokeHandler(mixed $handler, Request $request, callable $resolve): Response
    {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0])) {
            $controller = $resolve($handler[0]);
            $result = $controller->{$handler[1]}($request);
        } elseif (is_callable($handler)) {
            $result = $handler($request);
        } else {
            throw new \RuntimeException('Invalid route handler.');
        }

        if ($result instanceof Response) {
            return $result;
        }
        return Response::html((string) $result);
    }

    private function normalizePattern(string $pattern): string
    {
        $clean = '/' . trim(preg_replace('#/+#', '/', $pattern) ?? $pattern, '/');
        return $clean === '' ? '/' : $clean;
    }

    private function compileRegex(string $pattern): string
    {
        $escaped = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}/',
            static function (array $m): string {
                $name = $m[1];
                $constraint = $m[2] ?? '[^/]+';
                return '(?P<' . $name . '>' . $constraint . ')';
            },
            $pattern
        );

        return '#^' . $escaped . '$#u';
    }
}
