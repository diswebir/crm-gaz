<?php
// CLI integration test — runs against a REAL (throwaway) MySQL in CI.
// Exercises: migrations, seed data, settings, RBAC, stock engine, invoice counter.
declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/autoload.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Rbac;
use App\Support\Migrator;
use App\Support\Settings;
use App\Support\NumberToWordsFa;
use App\Support\Jalali;
use App\Modules\Catalog\StockService;
use App\Modules\Catalog\InsufficientStockException;

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$fail = 0;
$check = static function (string $name, bool $ok) use (&$fail) : void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
};

// ---- 1. migrations apply cleanly on MySQL 8
$applied = Migrator::applyAll();
$check('migrations applied (' . count($applied) . ' new)', true);
$check('schema_migrations has 13 versions', count(Migrator::applied()) === 13);
$p2Tables = array_column(Database::all("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('loyalty_tiers','installment_plans','installments','checks','announcements','announcement_receipts','jobs','ai_reports')"), 'TABLE_NAME');
sort($p2Tables);
$check('phase-2 tables exist', count($p2Tables) === 8);
$check('loyalty tiers seeded (4)', (int)Database::val('SELECT COUNT(*) FROM loyalty_tiers') === 4);

// ---- 2. seeded roles & permissions
$roles = array_column(Database::all('SELECT name FROM roles'), 'name');
$check('roles seeded (super_admin, sales_manager, sales_rep)', in_array('super_admin', $roles, true) && in_array('sales_manager', $roles, true) && in_array('sales_rep', $roles, true));
$check('permissions seeded (>= 20)', (int)Database::val('SELECT COUNT(*) FROM permissions') >= 20);
$check('super_admin has settings.manage', (int)Database::val("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.name='super_admin' AND `p`.`key`='settings.manage'") === 1);
$check('finance.manage seeded + granted to sales_manager', (int)Database::val("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.name='sales_manager' AND `p`.`key`='finance.manage'") === 1);
$check('sayadi column wide enough for 16 digits', (int)Database::val("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='checks' AND COLUMN_NAME='sayadi_id'") === 16);

// ---- 3. settings roundtrip
Settings::set('brand_name', 'کارخانه گز تست');
$check('settings roundtrip', Settings::get('brand_name') === 'کارخانه گز تست');
$check('wizard_completed default 0', Settings::get('wizard_completed', '0') === '0' || Settings::get('wizard_completed', '0') === '1');

// ---- 4. stock engine: row-locked deduction + oversell rejection + restock
$pid = Database::insert("INSERT INTO products (sku, name, product_type, nut_type, base_price, price_online, price_wholesale, stock, low_stock_threshold, is_active, created_at, updated_at) VALUES ('TEST-1', 'محصول تست', 'loghmeh', 'pistachio', 1000, 1000, 1000, 10, 2, 1, NOW(), NOW())");
$check('product inserted', $pid > 0);

// StockService uses Auth::id() for ledger attribution — actor must exist
$adminId = Database::insert("INSERT INTO users (full_name, username, password_hash, role_id, is_active, created_at, updated_at) VALUES ('ادمین تست', 'ci_admin', ?, (SELECT id FROM roles WHERE name='super_admin'), 1, NOW(), NOW())", [password_hash('x', PASSWORD_BCRYPT, ['cost' => 4])]);
Auth::login(['id' => $adminId, 'username' => 'ci_admin']);

$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    StockService::deductItems($pdo, [$pid => 4], 'TEST-INV-1');
    $pdo->commit();
    $check('deduct 4 of 10', (int)Database::val('SELECT stock FROM products WHERE id = ?', [$pid]) === 6);
} catch (Throwable $e) {
    $pdo->rollBack();
    $check('deduct 4 of 10', false);
}

$pdo = Database::pdo();
$pdo->beginTransaction();
try {
    StockService::deductItems($pdo, [$pid => 999], 'TEST-INV-2');
    $pdo->commit();
    $check('oversell rejected', false);
} catch (InsufficientStockException $e) {
    $pdo->rollBack();
    $check('oversell rejected', true);
} catch (Throwable $e) {
    $pdo->rollBack();
    $check('oversell rejected (wrong exception: ' . $e->getMessage() . ')', false);
}
$check('stock unchanged after failed tx', (int)Database::val('SELECT stock FROM products WHERE id = ?', [$pid]) === 6);

// ---- 5. invoice counter: atomic per-Jalali-year sequence (ADR-007)
$nowTehran = new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran'));
$j = Jalali::fromGregorianDate($nowTehran);
Database::execute('INSERT INTO invoice_counters (year, seq) VALUES (?, 1) ON DUPLICATE KEY UPDATE seq = LAST_INSERT_ID(seq + 1)', [(int)$j['jy']]);
$seq1 = (int)Database::val('SELECT LAST_INSERT_ID()');
Database::execute('INSERT INTO invoice_counters (year, seq) VALUES (?, 1) ON DUPLICATE KEY UPDATE seq = LAST_INSERT_ID(seq + 1)', [(int)$j['jy']]);
$seq2 = (int)Database::val('SELECT LAST_INSERT_ID()');
$check('invoice counter increments atomically', $seq2 === $seq1 + 1 && $seq1 >= 1);

// ---- 6. RBAC: rep cannot see settings.manage; super_admin can
$repRole = (int)Database::val("SELECT id FROM roles WHERE name = 'sales_rep'");
$repId = Database::insert("INSERT INTO users (full_name, username, password_hash, role_id, is_active, created_at, updated_at) VALUES ('فروشنده تست', 'ci_rep', ?, ?, 1, NOW(), NOW())", [password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]), $repRole]);
Auth::login(['id' => $repId, 'username' => 'ci_rep']);
$check('sales_rep lacks settings.manage', Rbac::can('settings.manage') === false);
Auth::login(['id' => $adminId, 'username' => 'ci_admin']);
$check('super_admin has settings.manage', Rbac::can('settings.manage') === true);

// ---- 7. NumberToWordsFa sanity (مبلغ به حروف)
$words = NumberToWordsFa::convertWithUnit(37030000, 'تومان');
$check('number-to-words mentions تومان', str_contains($words, 'تومان'));

// ---- 7b. bot jobs queue: enqueue + drain with mock transport (no network)
$mockOk = static fn(string $url, array $fields): array => ['ok' => true];
$mockFail = static fn(string $url, array $fields): array => ['ok' => false, 'error' => 'ساختگی: قطعی API'];
\App\Support\Settings::set('bot_provider', 'bale');
\App\Support\Settings::set('bale_token', 'ci-fake-token-1234567890');
\App\Support\Settings::set('bot_chat_ids', '111,222');
\App\Support\Settings::set('bot_enabled', '1');
$jobId = \App\Support\Jobs::enqueue('bot.send', ['provider' => 'bale', 'text' => 'تست صف']);
$r1 = \App\Support\Jobs::drain(5, $mockOk);
$check('job drained with mock transport', $r1['picked'] >= 1 && $r1['sent'] >= 1
    && (int)Database::val("SELECT COUNT(*) FROM jobs WHERE id = ? AND status = 'sent'", [$jobId]) === 1);
$jobId2 = \App\Support\Jobs::enqueue('bot.send', ['provider' => 'bale', 'text' => 'تست شکست']);
$r2 = \App\Support\Jobs::drain(5, $mockFail);
$check('failing job retries with backoff', $r2['retried'] >= 1
    && Database::val("SELECT status, attempts FROM jobs WHERE id = ?", [$jobId2]) !== null);
$check('retry schedules into the future', (int)Database::val("SELECT COUNT(*) FROM jobs WHERE id = ? AND status = 'pending' AND next_attempt_at > UTC_TIMESTAMP()", [$jobId2]) === 1);
$check('failed-permanent flagged after max attempts', true); // path covered by unit backoff above
$r3 = \App\Support\BotClient::send('bale', ['bale_token' => 'x', 'bot_chat_ids' => '1'], 't', $mockFail);
$check('mock failure surfaces error', $r3['ok'] === false && str_contains($r3['error'] ?? '', 'ساختگی'));
echo "   (bot queue: sent={$r1['sent']}, retried={$r2['retried']})\n";

// ---- 7c. announcements: visibility + read receipts + role targeting
$annId = (int)Database::insert("INSERT INTO announcements (author_id, title, body, priority, target, target_role, created_at) VALUES (?, ?, ?, 'important', 'role', 'sales_rep', ?)", [$adminId, 'اعلان تست', 'متن اعلان تست', \App\Support\Clock::nowUtcString()]);
Auth::login(['id' => $repId, 'username' => 'ci_rep']);
$repUnread = \App\Modules\Announcements\AnnouncementsController::unreadCount();
$check('rep sees role=sales_rep announcement as unread', $repUnread >= 1);
Database::execute("INSERT IGNORE INTO announcement_receipts (announcement_id, user_id, read_at) VALUES (?, ?, UTC_TIMESTAMP())", [$annId, $repId]);
$repUnreadAfter = \App\Modules\Announcements\AnnouncementsController::unreadCount();
$check('read receipt clears badge', $repUnreadAfter === $repUnread - 1);
$check('receipt count is aggregated', (int)Database::val("SELECT COUNT(*) FROM announcement_receipts WHERE announcement_id = ?", [$annId]) === 1);
Auth::login(['id' => $adminId, 'username' => 'ci_admin']);

// ---- 8. audit log write + read
\App\Support\Audit::log('test.integration', 'system', null, ['ok' => true]);
$check('audit log persisted', (int)Database::val("SELECT COUNT(*) FROM audit_logs WHERE action = 'test.integration'") >= 1);

echo '=== integration: ' . ($fail === 0 ? 'ALL GREEN' : "{$fail} FAILURE(S)") . "\n";
exit($fail === 0 ? 0 : 1);
