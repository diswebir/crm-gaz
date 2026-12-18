<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;

final class AuthService
{
    private const SESSION_USER_KEY = '_auth_user_id';
    // Valid bcrypt hash of a random string used to equalize timing for unknown usernames
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    /** @var array<string, mixed>|null */
    private ?array $cachedUser = null;
    private bool $resolved = false;

    public function __construct(
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Attempt login with username or email and password.
     *
     * @return array<string, mixed>|null Authenticated user (with permissions) or null on failure
     */
    public function attempt(string $identity, string $password, ?Request $request = null): ?array
    {
        $user = $this->users->findByUsernameOrEmail($identity);
        $hash = $user !== null ? (string) $user['password_hash'] : self::DUMMY_HASH;
        $validPassword = password_verify($password, $hash);

        if ($user === null || !$validPassword || (int) $user['is_active'] !== 1) {
            return null;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        $this->session->regenerate();
        $this->csrf->rotate();
        $this->session->set(self::SESSION_USER_KEY, (int) $user['id']);

        $this->users->updateLastLogin((int) $user['id']);

        $user['permissions'] = $this->roles->permissionsForRole((int) $user['role_id']);
        $this->cachedUser = $user;
        $this->resolved = true;

        $this->audit->log($user, 'auth.login', 'user', (int) $user['id'], null, ['username' => $user['username']], $request);

        return $user;
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->resolved) {
            return $this->cachedUser;
        }

        $this->resolved = true;
        $id = $this->session->get(self::SESSION_USER_KEY);
        if (!is_int($id) && !ctype_digit((string) $id)) {
            $this->cachedUser = null;
            return null;
        }

        $user = $this->users->findById((int) $id, false);
        if ($user === null || (int) $user['is_active'] !== 1) {
            // Evict deactivated or soft-deleted user immediately
            $this->session->forget(self::SESSION_USER_KEY);
            $this->cachedUser = null;
            return null;
        }

        $user['permissions'] = $this->roles->permissionsForRole((int) $user['role_id']);
        $this->cachedUser = $user;
        return $this->cachedUser;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): ?int
    {
        $u = $this->user();
        return $u !== null ? (int) $u['id'] : null;
    }

    public function flushCache(): void
    {
        $this->cachedUser = null;
        $this->resolved = false;
    }

    public function logout(?Request $request = null): void
    {
        $current = $this->user();
        if ($current !== null) {
            $this->audit->log($current, 'auth.logout', 'user', (int) $current['id'], null, null, $request);
        }

        $this->cachedUser = null;
        $this->resolved = true;
        $this->session->destroy();
        $this->session->start($request?->isHttps() ?? false);
        $this->session->regenerate();
        $this->csrf->rotate();
    }
}
