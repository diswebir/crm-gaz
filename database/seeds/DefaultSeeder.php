<?php

declare(strict_types=1);

namespace Database\Seeds;

use App\Core\Database;

/**
 * Idempotent initial seed for system roles, granular permissions, and shipping methods.
 */
final class DefaultSeeder
{
    public function __construct(private readonly Database $db)
    {
    }

    public function seed(): void
    {
        $this->db->transaction(function (): void {
            $now = gmdate('Y-m-d H:i:s');
            $ignore = $this->db->insertIgnoreKeyword();

            // 1. System roles
            $roles = [
                ['super_admin', 'مدیرکل', 100, 1],
                ['sales_manager', 'مدیر فروش', 50, 1],
                ['sales_rep', 'کارشناس فروش', 10, 1],
            ];
            foreach ($roles as [$slug, $nameFa, $level, $isSystem]) {
                $this->db->execute(
                    "{$ignore} INTO roles (slug, name_fa, hierarchy_level, is_system, created_at) VALUES (?, ?, ?, ?, ?)",
                    [$slug, $nameFa, $level, $isSystem, $now]
                );
            }

            // 2. Granular permissions catalog
            $permissions = [
                ['dashboard.view_all', 'مشاهده آمار کل کارخانه', 'dashboard'],
                ['dashboard.view_own', 'مشاهده داشبورد شخصی', 'dashboard'],
                ['customers.view_all', 'مشاهده همه مشتریان', 'customers'],
                ['customers.view_own', 'مشاهده مشتریان خود', 'customers'],
                ['customers.create', 'ثبت مشتری جدید', 'customers'],
                ['customers.edit_all', 'ویرایش همه مشتریان', 'customers'],
                ['customers.edit_own', 'ویرایش مشتریان خود', 'customers'],
                ['customers.delete', 'حذف مشتری', 'customers'],
                ['customers.transfer', 'انتقال مشتری بین فروشندگان', 'customers'],
                ['customers.export', 'خروجی اکسل و PDF مشتریان', 'customers'],
                ['invoices.view_all', 'مشاهده همه فاکتورها', 'invoices'],
                ['invoices.view_own', 'مشاهده فاکتورهای خود', 'invoices'],
                ['invoices.create', 'صدور فاکتور و پیش‌فاکتور', 'invoices'],
                ['invoices.edit_all', 'ویرایش همه فاکتورها', 'invoices'],
                ['invoices.edit_own', 'ویرایش پیش‌فاکتورها و وضعیت فاکتورهای خود', 'invoices'],
                ['invoices.cancel_all', 'ابطال فاکتور', 'invoices'],
                ['invoices.cancel_own', 'ابطال فاکتورهای خود', 'invoices'],
                ['products.view', 'مشاهده محصولات و موجودی', 'products'],
                ['products.manage', 'مدیریت محصولات، قیمت و موجودی', 'products'],
                ['shipping.manage', 'مدیریت روش‌های ارسال', 'shipping'],
                ['staff.view', 'مشاهده لیست کارمندان', 'staff'],
                ['staff.manage', 'ایجاد و ویرایش کارمندان', 'staff'],
                ['staff.delete', 'حذف کارمند با انتقال مشتری', 'staff'],
                ['settings.manage', 'مدیریت تنظیمات سیستم و برندینگ', 'settings'],
                ['audit.view', 'مشاهده گزارش ممیزی و امنیت', 'audit'],
                ['announcements.manage', 'مدیریت اعلانات داخلی', 'announcements'],
                ['backups.manage', 'پشتیبان‌گیری و بازیابی دیتابیس', 'backups'],
                ['bots.manage', 'تنظیمات بات بله و تلگرام', 'bots'],
            ];
            foreach ($permissions as [$slug, $nameFa, $module]) {
                $this->db->execute(
                    "{$ignore} INTO permissions (slug, name_fa, module) VALUES (?, ?, ?)",
                    [$slug, $nameFa, $module]
                );
            }

            // Build lookup maps
            $roleMap = [];
            foreach ($this->db->fetchAll('SELECT id, slug FROM roles') as $r) {
                $roleMap[$r['slug']] = (int) $r['id'];
            }
            $permMap = [];
            foreach ($this->db->fetchAll('SELECT id, slug FROM permissions') as $p) {
                $permMap[$p['slug']] = (int) $p['id'];
            }

            // 3. Role -> Permission matrix (mirrors docs/00_ARCHITECTURE.md section 5)
            $matrix = [
                'super_admin' => array_keys($permMap),
                'sales_manager' => [
                    'dashboard.view_all',
                    'dashboard.view_own',
                    'customers.view_all',
                    'customers.view_own',
                    'customers.create',
                    'customers.edit_all',
                    'customers.edit_own',
                    'customers.delete',
                    'customers.transfer',
                    'customers.export',
                    'invoices.view_all',
                    'invoices.view_own',
                    'invoices.create',
                    'invoices.edit_all',
                    'invoices.edit_own',
                    'invoices.cancel_all',
                    'products.view',
                    'products.manage',
                    'shipping.manage',
                    'staff.view',
                    'staff.manage',
                    'audit.view',
                    'announcements.manage',
                ],
                'sales_rep' => [
                    'dashboard.view_own',
                    'customers.view_own',
                    'customers.create',
                    'customers.edit_own',
                    'invoices.view_own',
                    'invoices.create',
                    'invoices.edit_own',
                    'products.view',
                ],
            ];

            foreach ($matrix as $roleSlug => $permSlugs) {
                $roleId = $roleMap[$roleSlug];
                foreach ($permSlugs as $permSlug) {
                    if (!isset($permMap[$permSlug])) {
                        continue;
                    }
                    $this->db->execute(
                        "{$ignore} INTO role_permissions (role_id, permission_id) VALUES (?, ?)",
                        [$roleId, $permMap[$permSlug]]
                    );
                }
            }

            // 4. Default shipping methods (only insert if missing by code)
            $shippingMethods = [
                ['تحویل حضوری', 'pickup', 0, 1],
                ['پیک موتوری', 'courier', 0, 2],
                ['پست پیشتاز', 'post', 0, 3],
                ['تیپاکس', 'tipax', 0, 4],
                ['باربری (سفارش عمده)', 'freight', 0, 5],
            ];
            foreach ($shippingMethods as [$name, $code, $fee, $order]) {
                $exists = $this->db->fetchColumn(
                    'SELECT id FROM shipping_methods WHERE code = ? LIMIT 1',
                    [$code]
                );
                if ($exists === false) {
                    $this->db->execute(
                        'INSERT INTO shipping_methods (name, code, default_fee, is_active, sort_order, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?, ?)',
                        [$name, $code, $fee, $order, $now, $now]
                    );
                }
            }

            // 5. Default loyalty tiers (Phase 2 — FR-06)
            $tiers = [
                ['bronze', 'برنزی', '#b45309', 0, 1, '0.00', 10],
                ['silver', 'نقره‌ای', '#64748b', 5000000, 3, '2.00', 20],
                ['gold', 'طلایی', '#d97706', 20000000, 6, '5.00', 30],
                ['diamond', 'الماس', '#0284c7', 60000000, 12, '8.00', 40],
            ];
            foreach ($tiers as [$slug, $nameFa, $color, $minSpend, $minOrders, $disc, $prio]) {
                $this->db->execute(
                    "{$ignore} INTO loyalty_tiers (slug, name_fa, color_hex, min_spend, min_orders, discount_percent, priority, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)",
                    [$slug, $nameFa, $color, $minSpend, $minOrders, $disc, $prio, $now, $now]
                );
            }

            // 6. Default seasonal & CRM tags (Phase 2 — ENH-04)
            $tags = [
                ['nowruz', 'نوروز', '#059669'],
                ['yalda', 'یلدا', '#e11d48'],
                ['corporate-gift', 'هدایای سازمانی', '#4f46e5'],
                ['vip', 'مشتری ویژه (VIP)', '#d97706'],
            ];
            foreach ($tags as [$slug, $nameFa, $color]) {
                $this->db->execute(
                    "{$ignore} INTO customer_tags (slug, name_fa, color_hex, created_at) VALUES (?, ?, ?, ?)",
                    [$slug, $nameFa, $color, $now]
                );
            }
        });
    }
}
