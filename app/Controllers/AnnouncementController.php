<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Digits;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Policies\AuthorizationService;
use App\Repositories\AnnouncementRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\AuthService;

final class AnnouncementController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthorizationService $authz,
        private readonly AnnouncementRepository $announcements,
        private readonly RoleRepository $roles,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->auth->user();
        $canManage = $this->authz->can($actor, 'announcements.manage');

        return Response::html($this->view->render('announcements/index', [
            'title' => 'اعلانات و پیام‌های داخلی',
            'items' => $this->announcements->listForUser((int) $actor['id'], (int) $actor['role_id']),
            'adminItems' => $canManage ? $this->announcements->listAllForAdmin() : [],
            'priorities' => AnnouncementRepository::PRIORITIES,
            'canManage' => $canManage,
            'roles' => $canManage ? $this->roles->all() : [],
            'staffList' => $canManage ? $this->users->listActive() : [],
        ]));
    }

    public function store(Request $request): Response
    {
        $actor = $this->auth->user();
        $title = trim((string) $request->input('title', ''));
        $body = trim((string) $request->input('body', ''));
        $priority = trim((string) $request->input('priority', 'normal'));
        if (!array_key_exists($priority, AnnouncementRepository::PRIORITIES)) {
            $priority = 'normal';
        }
        $targetType = trim((string) $request->input('target_type', 'all'));
        if (!in_array($targetType, ['all', 'role', 'user'], true)) {
            $targetType = 'all';
        }
        $targetRoleId = $targetType === 'role' ? (int) $request->input('target_role_id', 0) : null;
        $targetUserId = $targetType === 'user' ? (int) $request->input('target_user_id', 0) : null;

        $errors = [];
        if ($title === '' || mb_strlen($title) > 190) {
            $errors['title'][] = 'عنوان اعلان الزامی است (حداکثر ۱۹۰ کاراکتر).';
        }
        if ($body === '') {
            $errors['body'][] = 'متن اعلان الزامی است.';
        }
        if ($targetType === 'role' && !$targetRoleId) {
            $errors['target_role_id'][] = 'نقش هدف را انتخاب کنید.';
        }
        if ($targetType === 'user' && !$targetUserId) {
            $errors['target_user_id'][] = 'کاربر هدف را انتخاب کنید.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $expiresAt = null;
        $expRaw = str_replace('-', '/', Digits::toLatin(trim((string) $request->input('expires_date', ''))));
        if ($expRaw !== '' && preg_match('/^(13|14)\d{2}\/\d{1,2}\/\d{1,2}$/', $expRaw)) {
            $g = Jalali::fromJalali($expRaw);
            if ($g !== null) {
                $expiresAt = Jalali::dayBoundsUtc($g . ' 12:00:00')['end'];
            }
        }

        $id = $this->announcements->create([
            'title' => $title,
            'body' => $body,
            'priority' => $priority,
            'target_type' => $targetType,
            'target_role_id' => $targetRoleId,
            'target_user_id' => $targetUserId,
            'created_by' => (int) $actor['id'],
            'author_name_snapshot' => (string) $actor['full_name'],
            'expires_at' => $expiresAt,
        ]);
        $this->audit->log($actor, 'announcement.created', 'announcement', $id, null, ['title' => $title, 'target_type' => $targetType], $request);
        $this->session->flash('success', 'اعلان جدید منتشر شد.');
        return Response::redirect($request->basePath() . '/announcements', 302);
    }

    public function markRead(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        if (!$this->announcements->markRead($id, (int) $actor['id'])) {
            throw new NotFoundException('اعلان مورد نظر یافت نشد.');
        }
        return Response::redirect($request->basePath() . '/announcements', 302);
    }

    public function destroy(Request $request): Response
    {
        $actor = $this->auth->user();
        $id = (int) $request->param('id');
        $this->announcements->softDelete($id);
        $this->audit->log($actor, 'announcement.deleted', 'announcement', $id, null, null, $request);
        $this->session->flash('success', 'اعلان حذف شد.');
        return Response::redirect($request->basePath() . '/announcements', 302);
    }

    public function unreadCount(Request $request): Response
    {
        $actor = $this->auth->user();
        $this->session->release();
        return Response::apiSuccess([
            'count' => $this->announcements->countUnread((int) $actor['id'], (int) $actor['role_id']),
        ]);
    }
}
