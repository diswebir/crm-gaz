<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\BackupService;

final class BackupController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly BackupService $backups,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::html($this->view->render('system/backups', [
            'title' => 'پشتیبان‌گیری و بازیابی پایگاه داده',
            'backups' => $this->backups->listBackups(),
        ]));
    }

    public function create(Request $request): Response
    {
        $actor = $this->auth->user();
        $info = $this->backups->createBackup($actor, $request);
        $this->session->flash('success', 'فایل پشتیبان «' . $info['filename'] . '» با موفقیت ایجاد شد.');
        return Response::redirect($request->basePath() . '/system/backups', 302);
    }

    public function download(Request $request): Response
    {
        $filename = (string) $request->param('filename');
        $this->session->release();
        $path = $this->backups->resolveDownloadPath($filename);
        return Response::file($path, 'application/sql; charset=UTF-8', [
            'Content-Disposition' => 'attachment; filename="' . basename($path) . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function restore(Request $request): Response
    {
        $actor = $this->auth->user();
        $filename = (string) $request->param('filename');
        $count = $this->backups->restoreBackup($actor, $filename, $request);
        $this->session->flash('success', 'بازیابی با موفقیت انجام شد (' . Digits::toPersian($count) . ' دستور SQL اجرا گردید).');
        return Response::redirect($request->basePath() . '/system/backups', 302);
    }

    public function delete(Request $request): Response
    {
        $actor = $this->auth->user();
        $filename = (string) $request->param('filename');
        $this->backups->deleteBackup($actor, $filename, $request);
        $this->session->flash('success', 'فایل پشتیبان حذف شد.');
        return Response::redirect($request->basePath() . '/system/backups', 302);
    }
}
