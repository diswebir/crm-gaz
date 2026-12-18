<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Repositories\FinanceRepository;
use App\Services\AuthService;
use App\Services\FinanceService;

final class FinanceController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly FinanceRepository $repo,
        private readonly FinanceService $finance,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function receivables(Request $request): Response
    {
        $actor = $this->auth->user();
        $filter = trim((string) $request->query('filter', 'upcoming'));
        if (!in_array($filter, ['upcoming', 'overdue', 'all'], true)) {
            $filter = 'upcoming';
        }
        $data = $this->repo->listReceivables($this->authz->invoiceScope($actor), $filter);
        return Response::html($this->view->render('finance/receivables', [
            'title' => 'مطالبات، اقساط و چک‌های صیادی',
            'filter' => $filter,
            'installments' => $data['installments'],
            'checks' => $data['checks'],
            'summary' => $data['summary'],
            'checkStatuses' => FinanceRepository::CHECK_STATUSES,
            'installmentStatuses' => FinanceRepository::INSTALLMENT_STATUSES,
        ]));
    }

    public function createPlan(Request $request): Response
    {
        $actor = $this->auth->user();
        $invoiceId = (int) $request->param('id');
        $this->finance->createInstallmentPlan($actor, $invoiceId, $request->post(), $request);
        $this->session->flash('success', 'برنامه اقساط فاکتور با موفقیت ایجاد شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $invoiceId, 302);
    }

    public function payInstallment(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $invoiceId = $this->finance->markInstallmentPaid($actor, $id, trim((string) $request->input('notes', '')), $request);
        $this->session->flash('success', 'قسط پرداخت و مبلغ پرداختی فاکتور به‌روزرسانی شد.');
        $returnTo = (string) $request->input('return_to', '/invoices/' . $invoiceId);
        if (!str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
            $returnTo = '/invoices/' . $invoiceId;
        }
        return Response::redirect($request->basePath() . $returnTo, 302);
    }

    public function storeCheck(Request $request): Response
    {
        $actor = $this->auth->user();
        $invoiceId = (int) $request->param('id');
        $this->finance->createCheck($actor, $invoiceId, $request->post(), $request->file('image'), $request);
        $this->session->flash('success', 'چک صیادی با موفقیت ثبت شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $invoiceId, 302);
    }

    public function updateCheckStatus(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $status = trim((string) $request->input('status', ''));
        $invoiceId = $this->finance->updateCheckStatus($actor, $id, $status, $request);
        $this->session->flash('success', 'وضعیت چک به‌روزرسانی شد.');
        $returnTo = (string) $request->input('return_to', '/invoices/' . $invoiceId);
        if (!str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
            $returnTo = '/invoices/' . $invoiceId;
        }
        return Response::redirect($request->basePath() . $returnTo, 302);
    }

    public function deleteCheck(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $invoiceId = $this->finance->deleteCheck($actor, $id, $request);
        $this->session->flash('success', 'چک حذف شد.');
        return Response::redirect($request->basePath() . '/invoices/' . $invoiceId, 302);
    }

    public function checkImage(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->session->release();
        $info = $this->finance->resolveCheckImage($actor, $id);
        return Response::file($info['path'], $info['mime'], [
            'Content-Disposition' => 'inline; filename="' . basename($info['path']) . '"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
