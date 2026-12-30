<?php
declare(strict_types=1);

namespace App\Modules\Announcements;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Jalali;
use App\Support\PersianText;

/**
 * FR-19 — Internal announcements with read receipts.
 * Visibility: target=all → everyone; target=role → that role; target=users → listed user ids.
 * Reading the feed marks every visible announcement as read for the current user.
 */
final class AnnouncementsController
{
    public const PRIORITY_LABELS = ['normal' => 'عادی', 'important' => 'مهم', 'urgent' => 'فوری'];

    /** SQL fragment: announcements visible to ($userId, $roleName). Returns [sql, params]. */
    private static function visibilitySql(int $userId, string $roleName): array
    {
        return [
            "(a.target = 'all'
              OR (a.target = 'role' AND a.target_role = ?)
              OR (a.target = 'users' AND JSON_CONTAINS(a.target_user_ids, CAST(? AS JSON))))",
            [$roleName, $userId],
        ];
    }

    private static function canManage(): bool
    {
        $u = Auth::user();
        return $u !== null && in_array($u['role'] ?? '', ['super_admin', 'sales_manager'], true);
    }

    /** Light badge counter for the topbar — one indexed query, fail-soft to 0. */
    public static function unreadCount(): int
    {
        $user = Auth::user();
        if ($user === null) {
            return 0;
        }
        [$vis, $params] = self::visibilitySql((int)$user['id'], (string)$user['role']);
        return (int)Database::val(
            "SELECT COUNT(*) FROM announcements a
             WHERE (a.expires_at IS NULL OR a.expires_at > ?) AND {$vis}
               AND NOT EXISTS (SELECT 1 FROM announcement_receipts r WHERE r.announcement_id = a.id AND r.user_id = ?)",
            array_merge([Clock::nowUtcString()], $params, [(int)$user['id']])
        );
    }

    public function index(): void
    {
        $user = Auth::requireLogin();
        $uid = (int)$user['id'];
        $role = (string)$user['role'];
        $now = Clock::nowUtcString();
        // Mark everything currently visible as read (receipts) — reading the feed IS reading.
        [$vis, $visParams] = self::visibilitySql($uid, $role);
        Database::execute(
            "INSERT IGNORE INTO announcement_receipts (announcement_id, user_id, read_at)
             SELECT a.id, ?, ? FROM announcements a
             WHERE (a.expires_at IS NULL OR a.expires_at > ?) AND {$vis}",
            array_merge([$uid, $now, $now], $visParams)
        );
        $rows = Database::all(
            "SELECT a.*, u.full_name AS author_name,
                    (SELECT COUNT(*) FROM announcement_receipts r WHERE r.announcement_id = a.id) AS read_count
             FROM announcements a
             JOIN users u ON u.id = a.author_id
             WHERE (a.expires_at IS NULL OR a.expires_at > ?) AND {$vis}
             ORDER BY FIELD(a.priority, 'urgent', 'important', 'normal'), a.id DESC
             LIMIT 100",
            array_merge([$now], $visParams)
        );
        View::render('announcements/index', [
            'announcements' => $rows,
            'canManage' => self::canManage(),
            'currentUserId' => $uid,
        ]);
    }

    public function create(): void
    {
        Auth::requireLogin();
        if (!self::canManage()) {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        $users = Database::all(
            "SELECT id, full_name, role_label FROM (
                SELECT u.id, u.full_name, r.label_fa AS role_label, r.name AS role_name
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.deleted_at IS NULL AND u.is_active = 1
             ) t ORDER BY full_name LIMIT 500"
        );
        $roles = Database::all("SELECT name, label_fa FROM roles ORDER BY id");
        View::render('announcements/create', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function store(): void
    {
        $user = Auth::requireLogin();
        if (!self::canManage()) {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        $title = trim((string)Request::input('title', ''));
        $body = trim((string)Request::input('body', ''));
        $priority = (string)Request::input('priority', 'normal');
        $target = (string)Request::input('target', 'all');
        $targetRole = trim((string)Request::input('target_role', ''));
        $targetUserIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['target_user_ids'] ?? [])), static fn($id) => $id > 0)));
        $expiresRaw = trim(PersianText::toEn((string)Request::input('expires_at', '')));
        if ($title === '' || $body === '') {
            Session::flash('error', 'عنوان و متن اعلان الزامی است.');
            redirect('/announcements/create');
        }
        if (mb_strlen($title) > 200) {
            Session::flash('error', 'عنوان حداکثر ۲۰۰ کاراکتر است.');
            redirect('/announcements/create');
        }
        if (!isset(self::PRIORITY_LABELS[$priority])) {
            $priority = 'normal';
        }
        $targetRoleValue = null;
        $targetUsersJson = null;
        if ($target === 'role') {
            $validRole = Database::val('SELECT name FROM roles WHERE name = ?', [$targetRole]);
            if ($validRole === null) {
                Session::flash('error', 'نقش انتخاب‌شده معتبر نیست.');
                redirect('/announcements/create');
            }
            $targetRoleValue = $targetRole;
        } elseif ($target === 'users') {
            if ($targetUserIds === []) {
                Session::flash('error', 'حداقل یک کاربرِ هدف انتخاب کنید.');
                redirect('/announcements/create');
            }
            $marks = implode(',', array_fill(0, count($targetUserIds), '?'));
            $valid = array_map('intval', array_column(Database::all("SELECT id FROM users WHERE id IN ({$marks}) AND deleted_at IS NULL AND is_active = 1", $targetUserIds), 'id'));
            if ($valid === []) {
                Session::flash('error', 'کاربران انتخاب‌شده معتبر نیستند.');
                redirect('/announcements/create');
            }
            $targetUsersJson = json_encode($valid) ?: null;
        } else {
            $target = 'all';
        }
        $expiresAt = null;
        if ($expiresRaw !== '' && preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $expiresRaw, $m) && Jalali::isValid((int)$m[1], (int)$m[2], (int)$m[3])) {
            $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            $expiresAt = sprintf('%04d-%02d-%02d 23:59:59', $g['gy'], $g['gm'], $g['gd']);
        } elseif ($expiresRaw !== '') {
            Session::flash('error', 'تاریخ انقضا (جلالی) معتبر نیست.');
            redirect('/announcements/create');
        }
        $id = Database::insert(
            'INSERT INTO announcements (author_id, title, body, priority, target, target_role, target_user_ids, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int)$user['id'], $title, $body, $priority, $target, $targetRoleValue, $targetUsersJson, $expiresAt, Clock::nowUtcString()]
        );
        Audit::log('announcement.create', 'announcement', $id, ['target' => $target, 'priority' => $priority]);
        Session::flash('success', 'اعلان منتشر شد.');
        redirect('/announcements');
    }

    public function delete(string $id): void
    {
        $user = Auth::requireLogin();
        $row = Database::row('SELECT id, author_id FROM announcements WHERE id = ?', [(int)$id]);
        if ($row === null) {
            throw new \App\Core\HttpException(404, 'not_found');
        }
        if ((int)$row['author_id'] !== (int)$user['id'] && ($user['role'] ?? '') !== 'super_admin') {
            throw new \App\Core\HttpException(403, 'forbidden');
        }
        Database::execute('DELETE FROM announcements WHERE id = ?', [(int)$row['id']]);
        Audit::log('announcement.delete', 'announcement', (int)$row['id'], []);
        Session::flash('success', 'اعلان حذف شد.');
        redirect('/announcements');
    }
}
