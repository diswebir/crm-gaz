<?php
declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Request;
use App\Core\Response;
use App\Support\Clock;
use App\Support\Jobs;
use App\Support\Settings;
use App\Support\SqlDumper;

/**
 * Secret-key cron endpoint (ENH-04 / FR-17) — called by a hosting cron hitting
 * https://app/cron/drain?key=<settings.cron_key> once every 5–15 minutes.
 *
 * No session, no CSRF, no RBAC — the key IS the credential (32+ random hex).
 * Any mismatch (or an empty configured key) returns 404, never 403.
 */
final class CronController
{
    public function drain(): void
    {
        $configured = trim((string)Settings::get('cron_key', ''));
        $provided = (string)Request::query('key', '');
        if ($configured === '' || !hash_equals($configured, $provided)) {
            Response::html('<h1>404</h1>', 404);
        }

        $summary = ['ok' => true, 'at' => Clock::nowUtcString()];

        // 1) Overdue installment sweep (idempotent)
        try {
            $summary['installments_overdue'] = \App\Modules\Finance\FinanceController::markOverdue();
        } catch (\Throwable $e) {
            $summary['installments_overdue'] = 'error: ' . $e->getMessage();
        }

        // 2) Drain due bot jobs (limit 20 per cron tick)
        try {
            $summary['jobs'] = Jobs::drain(20);
        } catch (\Throwable $e) {
            $summary['jobs'] = ['error' => $e->getMessage()];
        }

        // 3) Optional scheduled backup (keeps last 3 dumps in storage/backups)
        if ((string)Settings::get('cron_backup', '0') === '1') {
            try {
                $dir = dirname(__DIR__, 3) . '/storage/backups';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $file = $dir . '/crm-gaz-' . gmdate('Y-m-d-His') . '.sql';
                $fh = fopen($file, 'wb');
                if ($fh !== false) {
                    SqlDumper::dump(static function (string $chunk) use ($fh): void {
                        fwrite($fh, $chunk);
                    });
                    fclose($fh);
                    // Retain only the 3 most recent dumps
                    $dumps = glob($dir . '/crm-gaz-*.sql') ?: [];
                    rsort($dumps);
                    foreach (array_slice($dumps, 3) as $old) {
                        @unlink($old);
                    }
                    $summary['backup'] = 'written: ' . basename($file);
                } else {
                    $summary['backup'] = 'error: cannot open ' . $file;
                }
            } catch (\Throwable $e) {
                $summary['backup'] = 'error: ' . $e->getMessage();
            }
        } else {
            $summary['backup'] = 'disabled';
        }

        Response::json($summary, 200);
    }
}
