<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\BotLogRepository;
use App\Repositories\JobRepository;
use App\Services\AuthService;
use App\Services\BotNotificationService;
use App\Services\QueueWorkerService;

final class IntegrationController
{
    public function __construct(
        private readonly string $rootPath,
        private readonly AuthService $auth,
        private readonly BotNotificationService $bots,
        private readonly BotLogRepository $botLogs,
        private readonly JobRepository $jobs,
        private readonly QueueWorkerService $worker,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function bots(Request $request): Response
    {
        return Response::html($this->view->render('integrations/bots', [
            'title' => 'اتصال ربات بله و تلگرام',
            'cfg' => $this->bots->getConfigMasked(),
            'logs' => $this->botLogs->listRecent(40),
            'cronSnippet' => '*/5 * * * * /usr/local/bin/php ' . $this->rootPath . '/cron/worker.php >/dev/null 2>&1',
        ]));
    }

    public function saveBots(Request $request): Response
    {
        $actor = $this->auth->user();
        $this->bots->saveConfig($actor, $request->post(), $request);
        $this->session->flash('success', 'تنظیمات ربات‌ها ذخیره شد (توکن‌ها به‌صورت رمزنگاری‌شده نگهداری می‌شوند).');
        return Response::redirect($request->basePath() . '/integrations/bots', 302);
    }

    public function testBot(Request $request): Response
    {
        $provider = $request->input('provider', 'bale') === 'telegram' ? 'telegram' : 'bale';
        $text = '✅ پیام آزمایشی از سیستم CRM گز — زمان: ' . \App\Core\Jalali::format(gmdate('Y-m-d H:i:s'), 'Y/m/d H:i');
        $this->bots->enqueueMessage($provider, $text, 'test');
        $stats = $this->worker->processBatch(5);

        if ($stats['succeeded'] > 0) {
            $this->session->flash('success', 'پیام آزمایشی با موفقیت ارسال شد.');
        } else {
            $this->session->flash('warning', 'پیام در صف قرار گرفت اما ارسال آن ناموفق بود. جدول گزارش‌ها را بررسی کنید.');
        }
        return Response::redirect($request->basePath() . '/integrations/bots', 302);
    }

    public function jobs(Request $request): Response
    {
        return Response::html($this->view->render('system/jobs', [
            'title' => 'صف کارهای پس‌زمینه (Queue)',
            'counts' => $this->jobs->counts(),
            'jobs' => $this->jobs->listRecent(100),
            'cronSnippet' => '*/5 * * * * /usr/local/bin/php ' . $this->rootPath . '/cron/worker.php >/dev/null 2>&1',
        ]));
    }

    public function runQueue(Request $request): Response
    {
        $stats = $this->worker->processBatch(25);
        $this->session->flash(
            'success',
            'پردازش صف انجام شد: ' . Digits::toPersian($stats['processed']) . ' مورد بررسی، ' . Digits::toPersian($stats['succeeded']) . ' موفق، ' . Digits::toPersian($stats['failed']) . ' ناموفق.'
        );
        return Response::redirect($request->basePath() . '/system/jobs', 302);
    }

    public function retryJob(Request $request): Response
    {
        $id = (int) $request->param('id');
        if ($this->jobs->retry($id)) {
            $this->session->flash('success', 'کار #' . Digits::toPersian($id) . ' مجدداً در صف قرار گرفت.');
        }
        return Response::redirect($request->basePath() . '/system/jobs', 302);
    }
}
