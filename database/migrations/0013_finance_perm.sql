-- 0013_finance_perm.sql — FR-14 permission: finance.manage (managers + super_admin)
INSERT INTO permissions (`key`, label_fa) VALUES ('finance.manage', 'مدیریت اقساط و چک‌های صیادی');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.`key` = 'finance.manage'
WHERE r.name = 'sales_manager';
-- super_admin implicitly holds every permission (Rbac::can).
