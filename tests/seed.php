<?php
// Seeds a throwaway CI database after installation to mimic post-setup state.
// Creates: installed.lock, wizard_completed=1, brand settings, admin + demo product + demo customer.
// Idempotent — safe to run multiple times. NEVER ship real credentials here.
declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/autoload.php';

use App\Core\Database;
use App\Support\Settings;

$base = dirname(__DIR__);
@mkdir($base . '/storage', 0775, true);
file_put_contents($base . '/storage/installed.lock', gmdate('c') . "\n");

Settings::set('wizard_completed', '1');
Settings::set('brand_name', 'کارخانه گز تست CI');
Settings::set('brand_tagline', 'تست یکپارچه');
Settings::set('invoice_prefix', 'INV');
Settings::set('tax_rate_default', '10');

$adminId = (int)(Database::val("SELECT id FROM users WHERE username = 'admin'") ?? 0);
if ($adminId === 0) {
    Database::insert(
        "INSERT INTO users (full_name, username, phone, password_hash, role_id, must_change_password, is_active, created_at, updated_at)
         VALUES ('مدیر ارشد تست', 'admin', '09120000000', ?, (SELECT id FROM roles WHERE name = 'super_admin'), 0, 1, NOW(), NOW())",
        [password_hash('Admin@12345', PASSWORD_BCRYPT, ['cost' => 10])]
    );
}

$productId = (int)(Database::val("SELECT id FROM products WHERE sku = 'CI-DEMO-1'") ?? 0);
if ($productId === 0) {
    $productId = Database::insert(
        "INSERT INTO products (sku, name, product_type, nut_type, nut_percent, weight_g, packaging, base_price, price_online, price_wholesale, stock, low_stock_threshold, is_active, created_at, updated_at)
         VALUES ('CI-DEMO-1', 'گز لقمه پسته‌ای تستی', 'loghmeh', 'pistachio', 40, 500, 'جعبه تست', 1000000, 950000, 800000, 100, 5, 1, NOW(), NOW())",
        []
    );
}

$customerId = (int)(Database::val("SELECT id FROM customers WHERE phone = '09120000001'") ?? 0);
if ($customerId === 0) {
    $adminId = (int)Database::val("SELECT id FROM users WHERE username = 'admin'");
    $customerId = Database::insert(
        "INSERT INTO customers (type, full_name, phone, city, channel, assigned_to, created_by, created_at, updated_at)
         VALUES ('individual', 'مشتری تست CI', '09120000001', 'تهران', 'in_person', ?, ?, NOW(), NOW())",
        [$adminId, $adminId]
    );
}

echo "seeded: admin=admin product={$productId} customer={$customerId}\n";
