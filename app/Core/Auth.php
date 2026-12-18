<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Session + bcrypt authentication with file-based login rate limiting.
 * Attempts are tracked per IP+username; 5 consecutive failures lock for 15 minutes.
 */
final class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 900;

    private static ?array $userCache = null;

    /** @return array{ok:bool, error?:string, locked_until?:int} */
    public static function attempt(string $username, string $password): array
    {
        $username = \App\Support\PersianText::toEn(trim($username));
        $lockKey = self::lockKey($username);
        $lockedUntil = self::lockedUntil($lockKey);
        if ($lockedUntil > time()) {
            \App\Support\Audit::log('auth.locked', 'user', null, ['username' => $username]);
            return ['ok' => false, 'error' => 'locked', 'locked_until' => $lockedUntil];
        }

        $user = Database::row(
            'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.username = ? AND u.deleted_at IS NULL LIMIT 1',
            [$username]
        );

        $ok = $user !== null && (int)$user['is_active'] === 1 && password_verify($password, (string)$user['password_hash']);
        if (!$ok) {
            self::recordFailure($lockKey);
            return ['ok' => false, 'error' => 'invalid'];
        }

        self::clearFailures($lockKey);
        self::login($user);
        return ['ok' => true];
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('user_id', (int)$user['id']);
        Session::set('login_at', time());
        self::$userCache = null;
        Database::execute('UPDATE users SET last_login_at = ? WHERE id = ?', [
            \App\Support\Clock::nowUtcString(),
            (int)$user['id'],
        ]);
        \App\Support\Audit::log('auth.login', 'user', (int)$user['id'], ['username' => $user['username']]);
    }

    public static function logout(): void
    {
        $uid = (int)(Session::get('user_id') ?? 0);
        if ($uid > 0) {
            \App\Support\Audit::log('auth.logout', 'user', $uid, []);
        }
        Session::destroy();
        self::$userCache = null;
    }

    public static function check(): bool
    {
        return Session::get('user_id') !== null;
    }

    public static function id(): ?int
    {
        $id = Session::get('user_id');
        return $id === null ? null : (int)$id;
    }

    /** @return array<string,mixed>|null id, full_name, username, role (role name), role_id, theme_pref, must_change_password */
    public static function user(): ?array
    {
        if (self::$userCache !== null) {
            return self::$userCache ?: null;
        }
        $id = Session::get('user_id');
        if ($id === null) {
            self::$userCache = [];
            return null;
        }
        $row = Database::row(
            'SELECT u.id, u.full_name, u.username, u.is_active, u.theme_pref, u.must_change_password,
                    r.id AS role_id, r.name AS role, r.label_fa AS role_label
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.deleted_at IS NULL AND u.is_active = 1 LIMIT 1',
            [(int)$id]
        );
        self::$userCache = $row ?: [];
        return $row ?: null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            Session::flash('error', 'برای ادامه ابتدا وارد شوید.');
            redirect('/login');
        }
        return $user;
    }

    public static function requirePerm(string $perm): array
    {
        $user = self::requireLogin();
        if (!Rbac::can($perm)) {
            throw new HttpException(403, 'forbidden');
        }
        return $user;
    }

    private static function lockKey(string $username): string
    {
        return hash('sha256', Request::ip() . '|' . mb_strtolower($username));
    }

    private static function storeFile(): string
    {
        $dir = Config::basePath() . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/login-attempts.json';
    }

    private static function readStore(): array
    {
        $file = self::storeFile();
        if (!is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        $data = $raw ? json_decode($raw, true) : [];
        return is_array($data) ? $data : [];
    }

    private static function writeStore(array $data): void
    {
        $file = self::storeFile();
        $tmp = $file . '.tmp';
        @file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
        @rename($tmp, $file);
    }

    private static function lockedUntil(string $key): int
    {
        $data = self::readStore();
        $rec = $data[$key] ?? null;
        return (int)($rec['locked_until'] ?? 0);
    }

    private static function recordFailure(string $key): void
    {
        $data = self::readStore();
        $rec = $data[$key] ?? ['fails' => 0, 'locked_until' => 0];
        $rec['fails'] = (int)$rec['fails'] + 1;
        if ($rec['fails'] >= self::MAX_ATTEMPTS) {
            $rec['locked_until'] = time() + self::LOCK_SECONDS;
            $rec['fails'] = 0;
        }
        $data[$key] = $rec;
        self::writeStore($data);
    }

    private static function clearFailures(string $key): void
    {
        $data = self::readStore();
        unset($data[$key]);
        self::writeStore($data);
    }
}
