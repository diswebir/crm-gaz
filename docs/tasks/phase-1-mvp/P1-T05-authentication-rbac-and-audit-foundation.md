---
id: P1-T05
title: Authentication, RBAC & Audit Foundation
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T02, P1-T04]
persona: Security Agent
req_ref: [FR-08, ENH-05, FR-15]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی سیستم احراز هویت امن (ورود/خروج با Rate Limit و چرخش نشست)، موتور مجوزدهی مرکزی (RBAC و ایزولاسیون ردیفی فروشندگان در لایه بک‌اند)، سرویس ثبت گزارش ممیزی غیرقابل تغییر (`AuditLogger`) و اندپوینت ذخیره حالت روشن/تیره کاربر.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Repositories (`app/Repositories/`):**
  - `RoleRepository.php`: Load roles, permissions by role ID (cached per request), role hierarchy lookup.
  - `UserRepository.php`: Find by ID/username/email (excluding soft-deleted unless explicitly asked for historical attribution), update `last_login_at`, update `theme_mode`/`theme_palette`, update `password_hash`, CRUD helpers for `P1-T06`.
  - `AuditLogRepository.php`: Append-only `insert()` and `list()` — **NO `update()` or `delete()` methods**.
- **Services (`app/Services/`):**
  - `AuthService.php`: `attempt(string $identity, string $password): ?array` (timing-safe `password_verify`, blocks `is_active = 0` or `deleted_at IS NOT NULL`, uses generic Persian error «نام کاربری یا رمز عبور نادرست است» to prevent account enumeration), `user()` (loads active user + role + permissions from DB on request so deactivated users are evicted immediately), `logout()`, regenerates session ID on login/logout.
  - `AuditLogger.php`: `log(?array $actor, string $action, string $entityType, ?int $entityId = null, ?array $old = null, ?array $new = null, ?Request $request = null): void` — strips sensitive keys (`password`, `password_hash`, `app_key`, `token`, `api_key`) automatically before JSON-encoding.
- **Policies (`app/Policies/`):**
  - `AuthorizationService.php`: `can(array $user, string $permission): bool`, `hasRole(array $user, string|array $slugs): bool`, `isAdminOrManager(array $user): bool`, `customerScope(array $user): ?int` (returns `null` if `customers.view_all`, else `(int) $user['id']`), `invoiceScope(array $user): ?int`, `authorize(array $user, string $permission): void` (throws `AuthorizationException` -> 403).
  - `CustomerPolicy.php`: `canView`, `canEdit`, `canDelete`, `canCreateInvoiceFor`.
  - `InvoicePolicy.php`: `canView`, `canEdit`, `canCancel`, `canPrint`.
  - `StaffPolicy.php`: `canManageTarget(array $actor, array $targetRoleOrUser)` (prevents `sales_manager` from touching `super_admin` or escalating role to `super_admin`; prevents self-deactivation/self-deletion).
- **Middleware (`app/Middleware/`):**
  - `AuthMiddleware.php`: Ensures authenticated, active, non-deleted user; otherwise clears session and redirects to `/login` (or `401` JSON).
  - `GuestMiddleware.php`: Redirects authenticated users from `/login` to `/dashboard`.
  - `PermissionMiddleware.php`: Factory/parameterized middleware checking required permission slug; returns `403` on denial.
- **Controllers & Views:**
  - `AuthController.php`: `GET /login`, `POST /login` (rate-limited: e.g. 10 attempts / 5 min per IP + username), `POST /logout` (CSRF-protected).
  - `ProfileController.php` (initial endpoint): `POST /api/v1/preferences/theme` (CSRF-protected, persists user's `theme_mode` `light|dark|system` and optional `theme_palette` to `users`).
  - `app/Views/auth/login.php`: Clean white-label login form displaying brand logo/name/tagline, Persian validation/flash messages, show/hide password toggle, RTL alignment.

## 🚫 Out of Scope (خارج از محدوده)
- No staff management UI (`P1-T06`).
- No Audit Log viewer page (Phase 2 `ENH-05`).
- No "forgot password via email/SMS" (admins reset staff passwords in `P1-T06`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `AuthorizationServiceTest`: Permission checks for `super_admin`, `sales_manager`, `sales_rep`; `customerScope()` returns `null` for admin/manager and user ID for `sales_rep`.
  - `CustomerPolicyTest` & `InvoicePolicyTest`: Rep A can view/edit own record, CANNOT view/edit/create invoice for Rep B's record; manager/admin can access all.
  - `StaffPolicyTest`: `sales_manager` cannot edit/deactivate `super_admin` or assign `super_admin` role; user cannot delete self.
  - `AuditLoggerTest`: Redacts `password`, `password_hash`, `token`, `app_key`, `api_key` recursively.
- **Integration / API & Security Tests:**
  - `AuthFlowTest`: Valid login succeeds, logs `auth.login` in `audit_logs`, updates `last_login_at`, invalid login returns generic error (same message for wrong password & nonexistent username).
  - Inactive user (`is_active = 0`) and soft-deleted user (`deleted_at IS NOT NULL`) cannot log in; deactivating a currently logged-in user causes next `AuthMiddleware` check to reject them.
  - Rate limit triggers `429` after exceeding login failure threshold.
  - `POST /logout` without CSRF is rejected; with CSRF clears session and logs `auth.logout`.
  - `POST /api/v1/preferences/theme` rejects invalid mode/palette values and persists valid ones.
- **UI / E2E / Manual Checks:**
  - Test login page with white-label logo/name, login as Super Admin, toggle dark/light mode, refresh page and verify mode persists without flicker, logout.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] ورود با `password_verify`، Rate Limiting، CSRF و چرخش شناسه نشست کار کند و پیام خطا یکسان (ضد-Enumeration) باشد.
- [x] کاربر غیرفعال یا حذف‌نرم‌شده نتواند وارد شود و در صورت داشتن نشست فعال، در درخواست بعدی خارج شود.
- [x] تمام Policyهای `CustomerPolicy`، `InvoicePolicy` و `StaffPolicy` به‌طور کامل و مستقل از فرانت‌اند پیاده‌سازی شوند.
- [x] `AuditLogger` فقط‌افزودنی (append-only) باشد و فیلدهای حساس را پیش از ذخیره سانسور کند.
- [x] تغییر حالت روشن/تیره کاربر در دیتابیس ذخیره شده و پس از رفرش باقی بماند.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/{RoleRepository,UserRepository,AuditLogRepository}.php`, `app/Services/{AuditLogger,AuthService}.php`, `app/Policies/{AuthorizationService,CustomerPolicy,InvoicePolicy,StaffPolicy}.php`, `app/Middleware/{AuthMiddleware,GuestMiddleware,PermissionMiddleware}.php`, `app/Controllers/{AuthController,ProfileController}.php`, `app/Views/auth/login.php`, `app/Views/profile/index.php`, `app/bootstrap.php`, `app/routes.php`, `assets/css/app.css` (rebuilt), `tests/Unit/AuthorizationAndAuditTest.php`, `tests/Integration/AuthFlowAndThemeTest.php`.
- **Test Results:** `npm run build:css` succeeded; `php -l` passed; `php tests/run.php` -> `48 passed, 0 failed, 48 total | Assertions: 481`.
- **Notes / Risks:** `AuthService::attempt()` equalizes timing using a constant dummy bcrypt hash for unknown usernames, rotates session ID & CSRF token on login/logout, and re-verifies active/non-deleted status from DB per request. `AuditLogRepository` deliberately omits `update()` and `delete()`.
