<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Services\AuthService;

final class AuthController
{
    private const MAX_ATTEMPTS = 10;
    private const DECAY_SECONDS = 300;
    private const GENERIC_ERROR = 'نام کاربری یا رمز عبور نادرست است.';

    public function __construct(
        private readonly AuthService $auth,
        private readonly Session $session,
        private readonly RateLimiter $limiter,
        private readonly View $view
    ) {
    }

    public function showLogin(Request $request): Response
    {
        return Response::html($this->view->render('auth/login', [
            'title' => 'ورود به سیستم',
        ], 'layouts/auth'));
    }

    public function login(Request $request): Response
    {
        $identity = strtolower(trim((string) $request->input('identity', '')));
        $password = (string) $request->input('password', '');

        $bucketKey = 'login:' . $request->ip() . ':' . hash('sha256', $identity);
        $ipBucketKey = 'login_ip:' . $request->ip();

        if ($this->limiter->tooManyAttempts($bucketKey, self::MAX_ATTEMPTS) || $this->limiter->tooManyAttempts($ipBucketKey, self::MAX_ATTEMPTS * 3)) {
            $retryAfter = max(1, $this->limiter->availableIn($bucketKey), $this->limiter->availableIn($ipBucketKey));
            $msg = 'تعداد تلاش‌های ناموفق ورود بیش از حد مجاز است. لطفاً ' . Digits::toPersian($retryAfter) . ' ثانیه دیگر دوباره تلاش کنید.';
            if ($request->wantsJson()) {
                throw new HttpException(429, $msg, 'RATE_LIMITED', ['Retry-After' => (string) $retryAfter]);
            }
            $this->session->flash('error', $msg);
            $this->session->flashInput(['identity' => $identity]);
            return Response::redirect($request->basePath() . '/login', 302)->withHeader('Retry-After', (string) $retryAfter);
        }

        Validator::assert(
            ['identity' => $identity, 'password' => $password],
            ['identity' => 'required|max:150', 'password' => 'required|max:128'],
            ['identity' => 'نام کاربری یا ایمیل', 'password' => 'رمز عبور']
        );

        $user = $this->auth->attempt($identity, $password, $request);
        if ($user === null) {
            $this->limiter->hit($bucketKey, self::DECAY_SECONDS);
            $this->limiter->hit($ipBucketKey, self::DECAY_SECONDS);

            if ($request->wantsJson()) {
                return Response::apiError('INVALID_CREDENTIALS', self::GENERIC_ERROR, 401);
            }
            $this->session->flash('error', self::GENERIC_ERROR);
            $this->session->flashInput(['identity' => $identity]);
            return Response::redirect($request->basePath() . '/login', 302);
        }

        $this->limiter->clear($bucketKey);
        $this->session->flash('success', 'خوش آمدید، ' . $user['full_name'] . '!');

        if ($request->wantsJson()) {
            return Response::apiSuccess([
                'user' => [
                    'id' => (int) $user['id'],
                    'full_name' => $user['full_name'],
                    'role_slug' => $user['role_slug'],
                ],
                'redirect' => $request->basePath() . '/dashboard',
            ]);
        }

        return Response::redirect($request->basePath() . '/dashboard', 302);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request);
        $this->session->flash('info', 'با موفقیت از حساب کاربری خود خارج شدید.');
        return Response::redirect($request->basePath() . '/login', 302);
    }
}
