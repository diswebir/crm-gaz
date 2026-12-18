<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly Session $session
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->auth->user() === null) {
            if ($request->wantsJson()) {
                throw new HttpException(401, 'لطفاً ابتدا وارد حساب کاربری خود شوید.', 'UNAUTHENTICATED');
            }
            $this->session->flash('warning', 'برای دسترسی به این بخش، لطفاً وارد حساب کاربری خود شوید.');
            return Response::redirect($request->basePath() . '/login', 302);
        }

        return $next($request);
    }
}
