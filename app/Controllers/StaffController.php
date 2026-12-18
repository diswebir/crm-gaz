<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\StaffService;

final class StaffController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly StaffService $staff,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'role' => trim((string) $request->query('role', '')),
            'status' => trim((string) $request->query('status', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->staff->list($filters, $page, 20);

        return Response::html($this->view->render('staff/index', [
            'title' => 'مدیریت کارمندان',
            'result' => $result,
            'filters' => $filters,
            'roles' => $this->roles->all(),
            'activeTargets' => $this->users->listActive(),
        ]));
    }

    public function create(Request $request): Response
    {
        $actor = $this->auth->user();
        return Response::html($this->view->render('staff/form', [
            'title' => 'افزودن کارمند جدید',
            'member' => null,
            'roles' => $this->staff->assignableRoles($actor),
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        $created = $this->staff->create($actor, $request->post(), $request);
        $this->session->flash('success', 'کارمند «' . $created['full_name'] . '» با موفقیت ایجاد شد.');
        return Response::redirect($request->basePath() . '/staff', 302);
    }

    public function edit(Request $request): Response
    {
        $actor = $this->auth->user();
        $member = $this->staff->findOrFail((int) $request->param('id'));

        return Response::html($this->view->render('staff/form', [
            'title' => 'ویرایش کارمند: ' . $member['full_name'],
            'member' => $member,
            'roles' => $this->staff->assignableRoles($actor),
        ]));
    }

    public function update(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        try {
            $updated = $this->staff->update($actor, $id, $request->post(), $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            $this->session->flashInput($request->post());
            return Response::redirect($request->basePath() . '/staff/' . $id . '/edit', 302);
        }

        $this->session->flash('success', 'اطلاعات «' . $updated['full_name'] . '» ذخیره شد.');
        return Response::redirect($request->basePath() . '/staff', 302);
    }

    public function toggleActive(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $active = (string) $request->input('is_active', '0') === '1';

        try {
            $updated = $this->staff->toggleActive($actor, $id, $active, $this->extractReassignmentPlan($request), $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($request->basePath() . '/staff', 302);
        }

        $msg = $active
            ? 'حساب «' . $updated['full_name'] . '» فعال شد.'
            : 'حساب «' . $updated['full_name'] . '» غیرفعال شد.';
        $this->session->flash('success', $msg);
        return Response::redirect($request->basePath() . '/staff', 302);
    }

    public function showDelete(Request $request): Response
    {
        $id = (int) $request->param('id');
        $member = $this->staff->findOrFail($id);
        $ownedCount = $this->staff->ownedCustomerCount($id);
        $targets = $this->users->listActive($id);

        return Response::html($this->view->render('staff/delete', [
            'title' => 'حذف امن کارمند: ' . $member['full_name'],
            'member' => $member,
            'ownedCount' => $ownedCount,
            'targets' => $targets,
        ]));
    }

    public function destroy(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $plan = $this->extractReassignmentPlan($request);

        try {
            $result = $this->staff->deleteWithReassignment($actor, $id, $plan, $request);
        } catch (ConflictException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($request->basePath() . '/staff/' . $id . '/delete', 302);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                throw $e;
            }
            $this->session->flashErrors($e->errors());
            return Response::redirect($request->basePath() . '/staff/' . $id . '/delete', 302);
        }

        if ($result['transferred_count'] > 0) {
            $this->session->flash(
                'success',
                'کارمند با موفقیت حذف شد و ' . Digits::toPersian($result['transferred_count']) . ' مشتری به‌صورت امن منتقل شدند.'
            );
        } else {
            $this->session->flash('success', 'کارمند با موفقیت حذف شد.');
        }

        if ($request->wantsJson()) {
            return Response::apiSuccess($result);
        }

        return Response::redirect($request->basePath() . '/staff', 302);
    }

    public function transferCustomers(Request $request): Response
    {
        $actor = $this->auth->user();
        $rawIds = $request->input('customer_ids', []);
        if (is_string($rawIds)) {
            $rawIds = array_filter(explode(',', $rawIds), static fn(string $s): bool => trim($s) !== '');
        }
        $targetUserId = (int) $request->input('target_user_id', 0);
        $reason = (string) $request->input('reason', '');

        $res = $this->staff->transferCustomers($actor, (array) $rawIds, $targetUserId, $reason, $request);

        if ($request->wantsJson()) {
            return Response::apiSuccess($res, 'انتقال مشتریان با موفقیت انجام شد.');
        }

        $this->session->flash('success', Digits::toPersian($res['count']) . ' مشتری با موفقیت منتقل شد.');
        $returnTo = trim((string) $request->input('return_to', ''));
        if ($returnTo !== '' && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//')) {
            return Response::redirect($request->basePath() . $returnTo, 302);
        }
        return Response::redirect($request->basePath() . '/customers', 302);
    }

    /** @return array<string, mixed> */
    private function extractReassignmentPlan(Request $request): array
    {
        $mode = trim((string) $request->input('reassignment_mode', $request->input('mode', '')));
        if ($mode === 'all') {
            return [
                'mode' => 'all',
                'target_user_id' => (int) $request->input('target_user_id', 0),
            ];
        }
        if ($mode === 'split') {
            $allocsRaw = $request->input('allocations', []);
            $allocs = [];
            if (is_array($allocsRaw)) {
                foreach ($allocsRaw as $key => $val) {
                    if (is_array($val) && isset($val['user_id'])) {
                        $allocs[] = [
                            'user_id' => (int) $val['user_id'],
                            'count' => (int) Digits::toLatin((string) ($val['count'] ?? 0)),
                        ];
                    } else {
                        $allocs[] = [
                            'user_id' => (int) $key,
                            'count' => (int) Digits::toLatin((string) $val),
                        ];
                    }
                }
            }
            $plan = ['mode' => 'split'];
            $mapRaw = $request->input('map');
            if (is_array($mapRaw)) {
                $plan['map'] = $mapRaw;
            } else {
                $plan['allocations'] = $allocs;
            }
            return $plan;
        }
        return [];
    }
}
