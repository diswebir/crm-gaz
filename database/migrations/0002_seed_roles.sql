-- 0002_seed_roles.sql — system roles, permission catalog, role assignments, base settings
INSERT INTO roles (name, label_fa, is_system, created_at) VALUES
('super_admin',   'مدیر ارشد',        1, NOW()),
('sales_manager', 'مدیر فروش',        1, NOW()),
('sales_rep',     'فروشنده / ویزیتور', 1, NOW());

INSERT INTO permissions (`key`, label_fa) VALUES
('staff.view',        'مشاهده کارکنان'),
('staff.create',      'ایجاد کارکن'),
('staff.edit',        'ویرایش کارکن'),
('staff.deactivate',  'غیرفعال‌سازی کارکن'),
('staff.delete',      'حذف کارکن'),
('staff.transfer',    'انتقال مشتری بین فروشندگان'),
('customers.view_own','مشاهده مشتریان خود'),
('customers.view_team','مشاهده مشتریان تیم'),
('customers.view_all','مشاهده همه مشتریان'),
('customers.create',  'ثبت مشتری'),
('customers.edit_own','ویرایش مشتریان خود'),
('customers.edit_all','ویرایش همه مشتریان'),
('customers.delete',  'حذف مشتری'),
('products.view',     'مشاهده محصولات'),
('products.manage',   'مدیریت محصولات'),
('invoices.create',   'صدور فاکتور'),
('invoices.view_own', 'مشاهده فاکتورهای خود'),
('invoices.view_all', 'مشاهده همه فاکتورها'),
('invoices.edit',     'ویرایش فاکتور'),
('invoices.cancel',   'لغو فاکتور'),
('reports.view',      'مشاهده گزارش‌ها'),
('audit.view',        'مشاهده لاگ ممیزی'),
('backup.download',   'دانلود بکاپ دیتابیس'),
('settings.manage',   'مدیریت تنظیمات'),
('search.use',        'جستجوی سراسری');

-- super_admin: everything
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name = 'super_admin';

-- sales_manager: everything except backup.download (super_admin only)
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'sales_manager' AND `p`.`key` <> 'backup.download';

-- sales_rep: own-scope only
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON `p`.`key` IN (
  'customers.view_own','customers.create','customers.edit_own',
  'products.view','invoices.create','invoices.view_own','search.use'
) WHERE r.name = 'sales_rep';

INSERT INTO settings (`key`, `value`, `updated_at`) VALUES
('currency',            'TOMAN', NOW()),
('tax_rate_default',    '10',    NOW()),
('invoice_prefix',      'INV',   NOW()),
('wizard_completed',    '0',     NOW()),
('default_theme',       'pistachio', NOW()),
('default_mode',        'light', NOW()),
('brand_name',          '',      NOW()),
('brand_tagline',       '',      NOW()),
('brand_phone',         '',      NOW()),
('brand_address',       '',      NOW()),
('brand_site',          '',      NOW()),
('brand_invoice_header','',      NOW()),
('brand_invoice_footer','با تشکر از انتخاب شما', NOW()),
('brand_receipt_thanks','با تشکر از خرید شما',   NOW());
