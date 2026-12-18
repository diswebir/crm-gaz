<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Services\InstallService;

final class InstallGuardMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly InstallService $installer)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $path = $request->path();
        $isInstallRoute = $path === '/install' || str_starts_with($path, '/install/');
        $isPublicPass = $path === '/health'
            || str_starts_with($path, '/assets/')
            || str_starts_with($path, '/media/branding/');

        $installed = $this->installer->isLocked();

        if ($installed) {
            if ($isInstallRoute) {
                throw new NotFoundException('صفحه یا مورد درخواستی یافت نشد.');
            }
            return $next($request);
        }

        // Not installed yet
        if ($isInstallRoute || $isPublicPass) {
            return $next($request);
        }

        if ($request->wantsJson()) {
            throw new HttpException(503, 'سیستم هنوز راه‌اندازی نشده است. لطفاً ویزارد نصب را تکمیل کنید.', 'NOT_INSTALLED');
        }

        return Response::redirect($request->basePath() . '/install', 302);
    }
}
