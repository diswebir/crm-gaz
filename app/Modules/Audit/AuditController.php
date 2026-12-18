<?php
declare(strict_types=1);

namespace App\Modules\Audit;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Support\AuditActions;
use App\Support\Jalali;
use App\Support\PersianText;

final class AuditController
{
    public function index(): void
    {
        Auth::requirePerm('audit.view');
        $filters = $this->filters();
        [$where, $params] = $this->where($filters);
        $page = max(1, (int)Request::query('page', 1));
        $per = 50;
        $total = (int)Database::val("SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE {$where}", $params);
        $rows = Database::all(
            "SELECT a.*, u.full_name AS user_name, u.username
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE {$where} ORDER BY a.id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per),
            $params
        );
        $users = Database::all('SELECT id, full_name FROM users ORDER BY full_name');
        View::render('audit/index', [
            'rows' => $rows,
            'users' => $users,
            'filters' => $filters,
            'total' => $total,
            'page' => $page,
            'pages' => (int)max(1, ceil($total / $per)),
            'actions' => AuditActions::MAP,
        ]);
    }

    public function export(): void
    {
        Auth::requirePerm('audit.view');
        $filters = $this->filters();
        [$where, $params] = $this->where($filters);
        $rows = Database::all(
            "SELECT a.*, u.full_name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE {$where} ORDER BY a.id DESC LIMIT 1000",
            $params
        );
        $csv = "\xEF\xBB\xBF" . "زمان,کاربر,عملیات,نوع موجودیت,شناسه,جزئیات,IP\n";
        foreach ($rows as $r) {
            $meta = $r['meta'] ? (string)$r['meta'] : '';
            $csv .= $this->csvLine([
                Jalali::format($r['created_at'], 'datetime'),
                (string)($r['user_name'] ?? 'سیستم'),
                AuditActions::label((string)$r['action']),
                (string)($r['entity_type'] ?? ''),
                (string)($r['entity_id'] ?? ''),
                $meta,
                (string)($r['ip'] ?? ''),
            ]);
        }
        \App\Core\Response::download('audit-export-' . date('Ymd-His') . '.csv', $csv, 'text/csv; charset=utf-8');
    }

    /** @return array<string,string> */
    private function filters(): array
    {
        return [
            'date_from' => trim(PersianText::toEn((string)Request::query('date_from', ''))),
            'date_to' => trim(PersianText::toEn((string)Request::query('date_to', ''))),
            'user_id' => (string)Request::query('user_id', ''),
            'action' => (string)Request::query('action', ''),
        ];
    }

    /** @return array{0:string,1:array} */
    private function where(array $f): array
    {
        $where = '1=1';
        $params = [];
        $parse = static function (string $s): ?string {
            if (!preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m)) {
                return null;
            }
            $g = Jalali::jalaliToGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
            return sprintf('%04d-%02d-%02d 00:00:00', $g['gy'], $g['gm'], $g['gd']);
        };
        $from = $parse($f['date_from']);
        $to = $parse($f['date_to']);
        if ($from !== null) {
            $where .= ' AND a.created_at >= ?';
            $params[] = (new \DateTimeImmutable($from, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        if ($to !== null) {
            $where .= ' AND a.created_at < ?';
            $params[] = (new \DateTimeImmutable($to, new \DateTimeZone('Asia/Tehran')))->setTimezone(new \DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d H:i:s');
        }
        if ($f['user_id'] !== '' && (int)$f['user_id'] > 0) {
            $where .= ' AND a.user_id = ?';
            $params[] = (int)$f['user_id'];
        }
        if ($f['action'] !== '') {
            if (str_ends_with($f['action'], '.*')) {
                $where .= ' AND a.action LIKE ?';
                $params[] = substr($f['action'], 0, -1) . '%';
            } else {
                $where .= ' AND a.action = ?';
                $params[] = $f['action'];
            }
        }
        return [$where, $params];
    }

    private function csvLine(array $fields): string
    {
        $line = [];
        foreach ($fields as $f) {
            $f = str_replace(["\r", "\n"], ' ', (string)$f);
            if (strpbrk($f, ",\"") !== false) {
                $f = '"' . str_replace('"', '""', $f) . '"';
            }
            $line[] = $f;
        }
        return implode(',', $line) . "\n";
    }
}
