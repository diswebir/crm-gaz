<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function html(string $html, int $status = 200): never
    {
        self::send($status, $html, 'text/html; charset=utf-8');
    }

    public static function text(string $text, int $status = 200): never
    {
        self::send($status, $text, 'text/plain; charset=utf-8');
    }

    public static function json(mixed $data, int $status = 200): never
    {
        self::send($status, (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json; charset=utf-8');
    }

    public static function download(string $filename, string $content, string $mime = 'application/octet-stream'): never
    {
        $filename = str_replace(["\r", "\n", '"'], '', $filename);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        http_response_code(200);
        echo $content;
        exit;
    }

    private static function send(int $status, string $body, string $contentType): never
    {
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit;
    }
}
