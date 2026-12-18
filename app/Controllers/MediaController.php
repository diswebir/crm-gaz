<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Serves uploaded branding assets with strict filename whitelisting (anti-path-traversal).
 */
final class MediaController
{
    private const MIME_MAP = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Session $session
    ) {
    }

    public function branding(Request $request): Response
    {
        $filename = (string) ($request->param('filename') ?? '');
        if (preg_match('/^[a-f0-9]{32}\.(png|jpg|jpeg|webp|ico)$/', $filename, $m) !== 1) {
            throw new NotFoundException('فایل یافت نشد.');
        }

        $baseDir = realpath($this->config->storagePath('uploads/branding'));
        if ($baseDir === false) {
            throw new NotFoundException('فایل یافت نشد.');
        }

        $fullPath = realpath($baseDir . DIRECTORY_SEPARATOR . $filename);
        if ($fullPath === false || !is_file($fullPath) || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
            throw new NotFoundException('فایل یافت نشد.');
        }

        // Release session lock before streaming binary content
        $this->session->release();

        $mime = self::MIME_MAP[$m[1]] ?? 'application/octet-stream';
        return Response::file($fullPath, $mime, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
