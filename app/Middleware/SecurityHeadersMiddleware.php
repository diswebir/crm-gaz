<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;

final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly ?Config $config = null)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);

        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $allowIframe = (bool) ($this->config?->get('app.allow_iframe_preview', false) ?? false);
        if (!$allowIframe) {
            $response = $response->withHeader('X-Frame-Options', 'SAMEORIGIN');
        }

        if ($request->isHttps()) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
