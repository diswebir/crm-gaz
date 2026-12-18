<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Digits;
use App\Core\Exceptions\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

final class RateLimitMiddleware implements MiddlewareInterface
{
    /** @param (callable(Request): string)|null $keyResolver */
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly string $bucket,
        private readonly int $maxAttempts,
        private readonly int $decaySeconds,
        private readonly ?\Closure $keyResolver = null
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $suffix = $this->keyResolver !== null ? ($this->keyResolver)($request) : $request->ip();
        $key = $this->bucket . ':' . $suffix;

        if ($this->limiter->tooManyAttempts($key, $this->maxAttempts)) {
            $retryAfter = max(1, $this->limiter->availableIn($key));
            throw new HttpException(
                429,
                'تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً ' . Digits::toPersian($retryAfter) . ' ثانیه دیگر تلاش کنید.',
                'RATE_LIMITED',
                ['Retry-After' => (string) $retryAfter]
            );
        }

        $this->limiter->hit($key, $this->decaySeconds);
        return $next($request);
    }
}
