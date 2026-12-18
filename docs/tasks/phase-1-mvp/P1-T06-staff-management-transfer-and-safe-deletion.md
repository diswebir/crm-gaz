---
id: P1-T06
title: Staff Management, Transfer & Safe Deletion
phase: 1
priority: High
status: DONE
dependencies: [P1-T05]
persona: Backend Agent
req_ref: [FR-08, ENH-05]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی ماژول کامل مدیریت کارمندان فروش (`FR-08`) شامل ایجاد/ویرایش/غیرفعالسازی/بازنشانی رمزعبور، انتقال تکی و گروهی مشتریان بین فروشندگان، و گردش‌کار حذف امن کارمند (مسدودیت حذف در صورت داشتن مشتری + انتقال مشتریان به یک یا چند فروشنده مقصد با حفظ کامل انتساب تاریخی فاکتورها).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Service (`app/Services/StaffService.php`):**
  - `list(array $filters, int $page, int $perPage)`: Lists active/inactive (non-deleted) staff with role info, assigned active customer count, and finalized invoice count.
  - `create(array $actor, array $data)`: Validates uniqueness of `username` (and `email` if provided) among non-deleted users; checks `StaffPolicy::canManageTarget()` so `sales_manager` cannot create `super_admin`; hashes password; logs `staff.created`.
  - `update(array $actor, int $id, array $data)`: Checks hierarchy policy; optional password reset; prevents demoting/deactivating self or the last remaining active `super_admin`; logs `staff.updated`.
  - `toggleActive(array $actor, int $id, bool $active)`: Blocks self-deactivation and last `super_admin` deactivation; if deactivating a rep who still owns customers, either blocks with clear message offering optional transfer workflow or explicitly shows assigned-customer warning and blocks deactivation until transferred (choose **safe default**: require reassignment when deactivating with `> 0` customers OR allow atomic reassignment payload in same call — document clearly: zero orphaned active customers!).
  - `transferCustomers(array $actor, array $customerIds, int $targetUserId, ?string $reason = null)`: Single & bulk transfer inside `Database::transaction()`. Verifies target user is active & non-deleted. Updates `customers.assigned_to = :target` **ONLY**; NEVER modifies `invoices.salesperson_id`. Logs `customers.transferred` in `audit_logs` with `customer_ids`, `from_map`, `to_user_id`, `count`, `reason`.
  - `deleteWithReassignment(array $actor, int $staffId, array $reassignmentPlan)`:
    - Requires `staff.delete` (`super_admin` only), blocks self-delete and last `super_admin`.
    - Counts non-deleted customers where `assigned_to = :staffId`.
    - If count > 0 and `$reassignmentPlan` is empty -> **throws `ConflictException`** («امکان حذف کارمند دارای مشتری وجود ندارد؛ ابتدا مشتریان را منتقل کنید»).
    - Supports **two reassignment modes** in one atomic transaction:
      1. **Single target (`mode = 'all'`):** Transfer all `N` customers to one active target salesperson (`target_user_id != $staffId`).
      2. **Split across multiple targets (`mode = 'split'`):** Accepts either explicit mapping `customer_id => target_user_id` (covering 100% of assigned customers) OR count-based/even distribution `[['user_id' => X, 'count' => K], ...]` whose sum equals `N` (ordered deterministically by `customers.id ASC`), with every target active, non-deleted, and `!= $staffId`.
    - Re-checks `COUNT(*) == 0` for `assigned_to = :staffId` inside the transaction before setting `users.deleted_at = NOW(), is_active = 0`.
    - **Preserves `invoices.salesperson_id` and `salesperson_name_snapshot`** untouched for all historical invoices!
    - Logs `staff.deleted` (with full reassignment summary) in `audit_logs`.
- **Controller (`app/Controllers/StaffController.php`) & Routes:**
  - `GET /staff` (`staff.view`)
  - `GET /staff/create`, `POST /staff` (`staff.manage`)
  - `GET /staff/{id}/edit`, `POST /staff/{id}` (`staff.manage`)
  - `POST /staff/{id}/toggle-active` (`staff.manage`)
  - `GET /staff/{id}/delete`, `POST /staff/{id}/delete` (`staff.delete`) — dedicated safe-deletion workflow showing owned customer count, single-target option, and multi-target split UI (explicit counts or even split).
  - `POST /customers/transfer` (`customers.transfer`) — endpoint for single/bulk transfer from Customer list & Profile.
- **Views (`app/Views/staff/`):** `index.php`, `form.php`, `delete.php` (RTL Persian, clear badges for role/status/customer count, Alpine.js helper for validating split sum equals total owned customers).

## 🚫 Out of Scope (خارج از محدوده)
- No custom role creation UI (the 3 system roles cover MVP; granular DB schema supports adding roles later).
- No customer CRUD screens (built in `P1-T09`, which will hook its bulk-transfer button into `POST /customers/transfer`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - Split allocation validator (rejects sum mismatch, rejects target == deleted staff, rejects inactive target, accepts exact sum).
- **Integration / API & Security Tests:**
  - `StaffManagementTest`:
    - `super_admin` creates, edits, resets password, toggles active for `sales_rep`.
    - `sales_manager` CANNOT create `super_admin`, CANNOT edit/deactivate existing `super_admin`, CANNOT delete any staff (`403`).
    - `sales_rep` CANNOT access any `/staff*` route or `POST /customers/transfer` (`403`).
    - `super_admin` CANNOT deactivate/delete self or the sole active `super_admin`.
    - Single & bulk `transferCustomers` updates `customers.assigned_to`, writes `audit_logs`, and **keeps existing `invoices.salesperson_id` unchanged**.
    - Deleting a salesperson who owns 5 customers without reassignment plan FAILS (`ConflictException`), leaving user active and 5 customers untouched.
    - Deleting a salesperson with `mode = 'all'` transfers all 5 to Rep B, soft-deletes Rep A, preserves Rep A's `invoices.salesperson_id`, logs `staff.deleted`.
    - Deleting a salesperson with `mode = 'split'` (e.g. 2 to Rep B, 3 to Rep C) leaves 0 customers on Rep A, 2 on B, 3 on C, soft-deletes Rep A, preserves all historical invoices' `salesperson_id`.
    - If one target in a split plan is invalid/inactive, the **entire transaction rolls back** (zero partial transfers, Rep A stays active).
    - Deleting a salesperson with 0 customers succeeds cleanly (soft delete).
- **UI / E2E / Manual Checks:**
  - Create two reps, transfer a customer, open safe-delete page for a rep with customers, test split-sum validation and complete deletion.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] مدیرکل و مدیر فروش (با رعایت سلسله‌مراتب) بتوانند کارمندان را مدیریت کنند و کارشناس فروش هیچ دسترسی نداشته باشد.
- [x] حذف کارمند دارای مشتری بدون انتقال مسدود شود و هیچ مشتری بدون صاحب (Orphan) ایجاد نگردد.
- [x] انتقال تکی/گروهی و تقسیم مشتریان بین **یک یا چند** فروشنده مقصد به‌صورت اتمیک انجام شده و در `audit_logs` ثبت شود.
- [x] پس از انتقال مشتری یا حذف کارمند، `invoices.salesperson_id` فاکتورهای تاریخی کاملاً دست‌نخورده باقی بماند.
- [x] حذف/غیرفعالسازی خود کاربر یا آخرین مدیرکل فعال مسدود باشد.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Services/StaffService.php`, `app/Controllers/StaffController.php`, `app/Views/staff/{index,form,delete}.php`, `app/bootstrap.php`, `app/routes.php`, `assets/css/app.css` (rebuilt), `tests/Integration/StaffManagementTest.php`.
- **Test Results:** `npm run build:css` succeeded (`assets/css/app.css` 36K, total `assets/` 564K); `php -l` passed on all 111 PHP files; `php tests/run.php` -> `52 passed, 0 failed, 52 total | Assertions: 528`; all Batch 2 views rendered HTTP 200 with zero warnings under strict `ErrorException` handler; zero `TODO`/`FIXME` and zero external CDN references.
- **Notes / Risks:** Both `deleteWithReassignment()` and `toggleActive(..., false)` execute customer reassignment inside `Database::writeTransaction()` with deterministic `customers.id ASC` ordering for count-based splits, explicit mapping support, and post-transfer `COUNT(*) == 0` re-check. Historical `invoices.salesperson_id` and `salesperson_name_snapshot` are never altered.
