<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;

final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $submitted = $request->input('_token');
        if (!is_string($submitted) || $submitted === '') {
            $submitted = $request->header('x-csrf-token');
        }

        if (!$this->csrf->validate($submitted)) {
            throw new HttpException(
                419,
                'توکن امنیتی (CSRF) نامعتبر یا منقضی است. لطفاً صفحه را بازآوری کرده و دوباره تلاش کنید.',
                'CSRF_MISMATCH'
            );
        }

        return $next($request);
    }
}
