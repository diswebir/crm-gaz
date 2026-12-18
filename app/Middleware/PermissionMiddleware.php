<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Policies\AuthorizationService;
use App\Services\AuthService;

final class PermissionMiddleware implements MiddlewareInterface
{
    /** @var string[] */
    private readonly array $requiredAny;

    /** @param string|string[] $permissions Single permission slug or list (OR semantics) */
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        string|array $permissions
    ) {
        $this->requiredAny = is_array($permissions)
            ? $permissions
            : array_values(array_filter(array_map('trim', explode('|', $permissions))));
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            throw new HttpException(401, 'لطفاً ابتدا وارد حساب کاربری خود شوید.', 'UNAUTHENTICATED');
        }
        if (!$this->authz->canAny($user, $this->requiredAny)) {
            throw new AuthorizationException('شما مجوز دسترسی به این بخش را ندارید.');
        }
        return $next($request);
    }
}
