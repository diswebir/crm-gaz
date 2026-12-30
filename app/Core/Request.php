<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function input(string $key, mixed $default = null): mixed
    {
        $src = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
        return $src[$key] ?? $default;
    }

    public static function all(): array
    {
        $m = self::method();
        return $m === 'POST' ? $_POST : $_GET;
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public static function enDigits(string $key, mixed $default = ''): string
    {
        return \App\Support\PersianText::toEn((string)self::input($key, $default));
    }

    public static function ip(): string
    {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function userAgent(): string
    {
        return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200);
    }

    /** @return array{tmp_name:string,name:string,size:int,error:int}|null */
    public static function file(string $key): ?array
    {
        if (empty($_FILES[$key]) || ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $_FILES[$key];
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }
}
