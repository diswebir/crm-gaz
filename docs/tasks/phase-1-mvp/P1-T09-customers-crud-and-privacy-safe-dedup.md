---
id: P1-T09
title: Customers CRUD & Privacy-Safe Deduplication
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T05, P1-T08]
persona: Backend Agent
req_ref: [FR-02, FR-08, ENH-03]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی ماژول مدیریت مشتریان (`FR-02`) برای مشتریان حقیقی و سازمانی پایه با برچسب‌گذاری کانال فروش، ایزولاسیون سخت‌گیرانه ردیفی فروشندگان در لایه دیتابیس، و تشخیص هوشمند مشتری تکراری با حفظ حریم خصوصی (`ENH-03`) به‌گونه‌ای که اطلاعات مشتری فروشنده دیگر هرگز افشا نشود.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Repository (`app/Repositories/CustomerRepository.php`):**
  - **Mandatory RBAC scope parameter** `?int $assignedToScope` on `paginate()`, `findById()`, `search()`:
    - When `$assignedToScope !== null`, SQL **always** appends `AND c.assigned_to = :scope_user_id`.
  - `findDuplicateByPhoneOrNationalId(string $phoneNormalized, ?string $nationalId, ?int $excludeId = null): ?array` — queries across **ALL** non-deleted customers (strictly inside `CustomerService` — never returned raw to `sales_rep`!).
  - `create()`, `update()`, `softDelete()`, `countByAssignee()`.
- **Service (`app/Services/CustomerService.php`):**
  - Validation: `customer_type` (`individual`/`organization`), `full_name` required, `company_name` required when `organization`, `channel` (`in_person`/`online`/`b2b`), `phone` required (normalized via `Digits::normalizeMobile()` when Iranian mobile; strips spaces/dashes for landlines), `secondary_phone` optional, `national_id` optional (when provided for `individual`, validates 10-digit Iranian National ID checksum), `birth_date_jalali` optional (parsed via `Jalali::fromJalali()` to Gregorian `DATE`), `postal_code` optional (10 digits), `email` optional, `default_shipping_method_id` optional (must exist & not deleted).
  - Assignment rule:
    - If actor is `sales_rep`: `assigned_to` is **forced** to `$actor['id']` (ignores any forged `assigned_to` in POST body!).
    - If actor is `super_admin` / `sales_manager`: may assign to any active, non-deleted user (defaults to actor if omitted).
  - **Privacy-Safe Duplicate Detection (`ENH-03`):**
    - On `create` and `update`, checks normalized `phone_normalized` and non-empty `national_id` across all non-deleted customers (excluding self on update).
    - If duplicate exists and is **owned by another rep** while actor is `sales_rep`: throws `ValidationException` / `ConflictException` with generic Persian message: *«مشتری با این شماره تماس یا کد ملی قبلاً در سیستم ثبت شده است.»* — **ZERO** leak of the other customer's name, ID, phone, or owning salesperson's name!
    - If duplicate is owned by the **same rep** OR actor has `customers.view_all`: provides helpful message indicating it already exists (and for managers, optionally the owning rep's name & link).
    - Provides `checkDuplicate()` helper for `GET /api/v1/customers/check-duplicate` with the exact same privacy rule (rate-limited to prevent phone-number enumeration/scraping!).
  - `audit_logs` on `customer.created`, `customer.updated`, `customer.deleted`.
- **Controller (`app/Controllers/CustomerController.php`) & Routes:**
  - `GET /customers` (`customers.view_own` or `customers.view_all`) — paginated table with basic filters (`q` name/company/phone/national_id, `channel`, `customer_type`, and `assigned_to` filter dropdown **only** for `customers.view_all`), plus checkboxes & bulk-transfer action bar **only** for `customers.transfer` (posting to `POST /customers/transfer` from `P1-T06`).
  - `GET /customers/create`, `POST /customers` (`customers.create`).
  - `GET /customers/{id}/edit`, `POST /customers/{id}` (`customers.edit_own` / `customers.edit_all` + `CustomerPolicy`).
  - `POST /customers/{id}/delete` (`customers.delete` — admin/manager only, soft delete).
  - `GET /api/v1/customers/check-duplicate` (authenticated + rate-limited).
  - `GET /api/v1/customers/search` (RBAC-scoped autocomplete for invoice form; calls `session_write_close()`).
- **Views (`app/Views/customers/`):** `index.php`, `form.php` (toggles `company_name` visibility based on `customer_type`, Jalali birth date input `1370/05/12` with Persian hint, live non-leaking duplicate check indicator).

## 🚫 Out of Scope (خارج از محدوده)
- No 360° Customer Profile view (`P1-T10`).
- No full organizational profile fields (`شناسه ملی`, `کد اقتصادی`, `سقف اعتبار` — Phase 2 `FR-13`).
- No advanced multi-criteria filters (spend range, birth month, last purchase, purchased product — Phase 2 `FR-10`).
- No Excel/PDF customer export (Phase 2 `FR-12`).
- No Telegram/Bale notification dispatch yet (Phase 2 `FR-17`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - Validation tests: valid/invalid National ID, invalid Jalali birth date (`1404/12/30`), missing `company_name` for `organization`, Persian digits in phone/postal code/birth date normalized correctly.
- **Integration / API & Security Tests:**
  - `CustomerIsolationSecurityTest`:
    - Rep A creates Customer 1; Rep B creates Customer 2.
    - Rep A's `GET /customers` and `/api/v1/customers/search` ONLY return Customer 1 (never Customer 2).
    - Rep A attempting `GET /customers/2/edit` or `POST /customers/2` receives `404`/`403` and Customer 2 remains unmodified.
    - Rep A forging `assigned_to = rep_b_id` on `POST /customers` still creates customer assigned to **Rep A**.
    - Rep A attempting `POST /customers/1/delete` receives `403`.
    - `sales_manager` and `super_admin` see both Customer 1 and Customer 2 and can filter by `assigned_to`.
  - `PrivacySafeDuplicateTest`:
    - Rep A registers `09123456789` (and National ID `0012345678` — valid checksum test ID).
    - Rep B tries registering `+98 912 345 6789` (Persian digits `۰۹۱۲۳۴۵۶۷۸۹`) or same National ID -> rejected with generic error; response payload/message does **NOT** contain Rep A's name, Customer 1's name, or Customer 1's ID!
    - `GET /api/v1/customers/check-duplicate` for Rep B returns `{ "exists": true }` with zero identifying fields of Customer 1.
    - Rate limiter blocks excessive scraping on `check-duplicate`.
    - Updating Customer 1 keeping its own phone does NOT trigger false duplicate.
- **UI / E2E / Manual Checks:**
  - Add an individual customer and an organization customer, switch between Rep A and Admin logins, verify isolation, bulk transfer checkbox bar, and duplicate error message.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] ثبت و ویرایش مشتری حقیقی و سازمانی پایه با کانال فروش، اعتبارسنجی ایرانی، تاریخ تولد شمسی و حذف نرم کار کند.
- [x] فروشنده هیچ راهی برای دیدن، جستجو، ویرایش یا حذف مشتری فروشنده دیگر نداشته باشد و `assigned_to` دستکاری‌شده نادیده گرفته شود.
- [x] تشخیص تکراری روی موبایل نرمال‌شده و کد ملی در کل سیستم کار کند و برای `sales_rep` هیچ اطلاعاتی از مشتری یا فروشنده دیگر افشا نکند.
- [x] تمام تست‌های جدید (به‌ویژه تست‌های IDOR و حفظ حریم خصوصی) و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/CustomerRepository.php`, `app/Services/CustomerService.php`, `app/Controllers/CustomerController.php`, `app/Views/customers/{index,form}.php`, `app/bootstrap.php`, `app/routes.php`, `tests/Security/CustomerIsolationAndDuplicateTest.php`.
- **Test Results:** `php -l` passed on all modified/created files; `php tests/run.php` -> `60 passed, 0 failed, 60 total | Assertions: 685`.
- **Notes / Risks:** Every scoped query in `CustomerRepository` enforces `AND c.assigned_to = ?` when `$assignedToScope !== null`. Duplicate checks for `sales_rep` on records owned by another rep return strictly `{ "exists": true }` on the rate-limited API (30 req / 60s) and a generic non-identifying Persian validation error on submit.
