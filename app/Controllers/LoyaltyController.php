<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Repositories\LoyaltyTierRepository;
use App\Services\AuthService;
use App\Services\LoyaltyService;

final class LoyaltyController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly LoyaltyService $loyalty,
        private readonly LoyaltyTierRepository $tiers,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $period = trim((string) $request->query('period', 'month'));
        if (!in_array($period, ['today', 'month', 'year', 'all'], true)) {
            $period = 'month';
        }
        return Response::html($this->view->render('loyalty/index', [
            'title' => 'باشگاه مشتریان و جدول برترین فروشندگان',
            'period' => $period,
            'leaderboard' => $this->loyalty->leaderboard($period),
            'tiers' => $this->tiers->listAll(),
            'distribution' => $this->loyalty->memberDistribution(),
            'canManage' => $this->authz->can($actor, 'settings.manage'),
        ]));
    }

    public function storeTier(Request $request): Response
    {
        $actor = $this->auth->user();
        $tier = $this->loyalty->saveTier($actor, $request->post(), null, $request);
        $this->session->flash('success', 'سطح وفاداری «' . $tier['name_fa'] . '» ایجاد شد.');
        return Response::redirect($request->basePath() . '/loyalty', 302);
    }

    public function updateTier(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $tier = $this->loyalty->saveTier($actor, $request->post(), $id, $request);
        $this->session->flash('success', 'سطح وفاداری «' . $tier['name_fa'] . '» به‌روزرسانی شد.');
        return Response::redirect($request->basePath() . '/loyalty', 302);
    }

    public function deleteTier(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->loyalty->deleteTier($actor, $id, $request);
        $this->session->flash('success', 'سطح وفاداری حذف شد.');
        return Response::redirect($request->basePath() . '/loyalty', 302);
    }

    public function recalculate(Request $request): Response
    {
        $actor = $this->auth->user();
        $count = $this->loyalty->recalculateAll($actor, $request);
        $this->session->flash('success', 'سطح وفاداری ' . Digits::toPersian($count) . ' مشتری با موفقیت بازمحاسبه شد.');
        return Response::redirect($request->basePath() . '/loyalty', 302);
    }
}
