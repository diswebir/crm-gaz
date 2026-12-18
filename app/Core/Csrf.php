<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        Session::start();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    public static function check(): void
    {
        Session::start();
        $given = (string)($_POST['_token'] ?? '');
        $known = (string)($_SESSION['_csrf'] ?? '');
        if ($given === '' || $known === '' || !hash_equals($known, $given)) {
            throw new HttpException(403, 'csrf_mismatch');
        }
    }
}
