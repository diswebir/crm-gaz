<?php
declare(strict_types=1);

namespace App\Modules\Backup;

use App\Core\Auth;
use App\Core\View;
use App\Support\Audit;
use App\Support\SqlDumper;

final class BackupController
{
    public function index(): void
    {
        Auth::requirePerm('backup.download');
        View::render('backup/index', []);
    }

    /** Streams a full SQL dump download (structure + data). */
    public function download(): void
    {
        Auth::requirePerm('backup.download');
        Audit::log('backup.download', 'system', null, []);

        $filename = 'crm-gaz-backup-' . gmdate('Ymd-His') . '.sql';
        // Buffer into a temp file to compute Content-Length (works on all shared hosts).
        $tmp = tempnam(sys_get_temp_dir(), 'crmdump_');
        $fh = fopen($tmp, 'wb');
        SqlDumper::dump(static function (string $chunk) use ($fh): void {
            fwrite($fh, $chunk);
        });
        fclose($fh);
        $size = filesize($tmp) ?: 0;
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . $size);
        header('Cache-Control: private, no-store');
        http_response_code(200);
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
}
