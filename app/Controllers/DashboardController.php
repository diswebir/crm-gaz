<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Jalali;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Repositories\DashboardRepository;
use App\Services\AuthService;

final class DashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly DashboardRepository $dashboards,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $todayLabel = Jalali::format(gmdate('Y-m-d H:i:s'), 'l j F Y');

        if ($this->authz->can($actor, 'dashboard.view_all')) {
            return Response::html($this->view->render('dashboard/admin', [
                'title' => 'داشبورد مدیریت',
                'stats' => $this->dashboards->adminSummary(),
                'todayLabel' => $todayLabel,
            ]));
        }

        return Response::html($this->view->render('dashboard/sales', [
            'title' => 'میز کار فروش',
            'stats' => $this->dashboards->salesRepSummary((int) $actor['id']),
            'todayLabel' => $todayLabel,
        ]));
    }
}
