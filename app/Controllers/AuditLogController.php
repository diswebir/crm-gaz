<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;

final class AuditLogController
{
    public function __construct(
        private readonly AuditLogRepository $logs,
        private readonly UserRepository $users,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'action' => trim((string) $request->query('action', '')),
            'entity_type' => trim((string) $request->query('entity_type', '')),
            'actor_user_id' => trim((string) $request->query('actor_user_id', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->logs->paginate($filters, $page, 40);

        return Response::html($this->view->render('system/audit_logs', [
            'title' => 'گزارش ممیزی و رویدادها (Audit Log)',
            'filters' => $filters,
            'result' => $result,
            'staffList' => $this->users->listActive(),
        ]));
    }
}
