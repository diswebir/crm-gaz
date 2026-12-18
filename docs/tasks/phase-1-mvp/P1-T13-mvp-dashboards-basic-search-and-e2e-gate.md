---
id: P1-T13
title: MVP Dashboards, Quick Search & Phase 1 Gate
phase: 1
priority: High
status: DONE
dependencies: [P1-T06, P1-T10, P1-T11, P1-T12]
persona: QA Agent
req_ref: [FR-11, FR-04, NFR]
---

## 🎯 Goal (هدف تسک)
تکمیل فاز ۱ (MVP) با پیاده‌سازی داشبوردهای نقش‌محور (مدیریتی و شخصی فروشنده) همراه با ویجت‌های دسترسی سریع (`FR-11`)، جستجوی سریع پایه در نوار بالا با رعایت RBAC، اجرای کامل تست‌های رگرسیون End-to-End و امنیتی، بررسی آماده-بودن استقرار cPanel و نگارش `README.md` اولیه برای گیت تأیید فاز ۱.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Dashboards (`FR-11`):**
  - `app/Repositories/DashboardRepository.php`: Single-purpose aggregate SQL queries (zero N+1, indexed filters on `status = 'finalized'`, `doc_type = 'invoice'`, `deleted_at IS NULL`; today & current Jalali month boundaries computed in `Asia/Tehran` and converted to UTC via `Jalali`!).
  - `app/Controllers/DashboardController.php`: `GET /` (redirects to `/dashboard` when logged in, `/login` when guest, `/install` when uninstalled) & `GET /dashboard`.
  - **Admin / Sales Manager View (`app/Views/dashboard/admin.php` — when `dashboard.view_all`):**
    - KPI cards: فروش امروز، فروش ماه جاری (شمسی)، تعداد فاکتورهای قطعی ماه، تعداد کل مشتریان فعال، کالاهای دارای کمبود موجودی (clickable -> `/products?low_stock=1`).
    - Quick-access shortcut widgets: ثبت مشتری جدید، صدور فاکتور جدید، افزودن محصول، مدیریت کارمندان، روش‌های ارسال، تنظیمات (only for `settings.manage`).
    - Channel breakdown summary (حضوری / اینترنتی / سازمانی — count, amount & percentage bar via clean CSS, no Chart.js needed yet).
    - Top salespeople table (current Jalali month) — strictly grouped by `invoices.salesperson_id` (preserving historical attribution even after customer transfers or staff soft-deletion!).
    - Recent invoices list (latest 8) & Low-stock alerts list (top 8).
  - **Salesperson View (`app/Views/dashboard/sales.php` — strictly scoped to `user.id`):**
    - KPI cards: فروش امروز من، فروش ماه جاری من، تعداد مشتریان من، فاکتورهای تسویه‌نشده من (count & sum).
    - Quick-access shortcut widgets: ثبت مشتری جدید، صدور فاکتور جدید، لیست مشتریان من، لیست فاکتورهای من.
    - My recent invoices (latest 8) & My recent customers (latest 5).
    - **ZERO** factory-wide totals or other salespeople's data leaked.
- **Basic Topbar Quick Search (`SearchService` & `SearchController`):**
  - `GET /search?q=...` (HTML) & `GET /api/v1/search?q=...` (JSON, calls `session_write_close()`).
  - Searches across:
    - Customers (name, company, phone, national ID) — **RBAC-scoped**.
    - Invoices (invoice number, customer name snapshot) — **RBAC-scoped**.
    - Products (name, SKU) — visible to all authenticated users (`products.view`).
  - Limits each section to top 5–8 matches; full `Ctrl+K` command palette + organizations/checks/staff added in Phase 2 `FR-04`.
- **MVP Documentation & cPanel Readiness Check:**
  - Create concise `README.md` (Persian with clear English technical commands/paths) explaining: MVP features, cPanel no-terminal upload & setup wizard steps, requirements, default roles, how to run tests locally, and a checklist for testing directly on real cPanel MySQL.
  - Run full `php -l` lint across every PHP file in the repo.
  - Run full automated test suite (Unit + Integration + Security + new `DashboardRbacTest`, `QuickSearchRbacTest`, `MvpEndToEndTest`).
  - Verify zero `// TODO`, `FIXME`, or external CDN URLs remain in production code.
  - Start live preview server (`start_process` bound to `0.0.0.0`) so the user can inspect the running MVP in their browser, and stop any duplicate temporary server cleanly.

## 🚫 Out of Scope (خارج از محدوده)
- No Chart.js interactive charts or analytics page (Phase 2 `FR-09`).
- No `Ctrl+K` global command palette or searching checks/staff/organizations (Phase 2 `FR-04`).
- No upcoming check/installment/birthday widgets (Phase 2 `FR-14` / `ENH-04`).
- Do NOT create Phase 2 task files yet — wait for explicit user approval of Phase 1 Gate!

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `JalaliMonthBoundsTest`: Current Jalali month start/end UTC boundaries match `Asia/Tehran` midnight (including DST-free Iran UTC+03:30 year-round).
- **Integration / API & Security Tests:**
  - `DashboardRbacTest`:
    - Admin sees combined revenue of Rep A + Rep B.
    - Rep A sees ONLY Rep A's revenue, customer count, and recent invoices (no Rep B numbers anywhere in HTML).
    - After transferring Rep A's customer (with a prior finalized invoice of 500,000) to Rep B and soft-deleting Rep A, Admin's top-salespeople snapshot STILL attributes that 500,000 to Rep A's `salesperson_id` / `salesperson_name_snapshot`, NOT Rep B!
  - `QuickSearchRbacTest`:
    - Searching for Rep B's customer phone or invoice number while logged in as Rep A returns **0** matching customers/invoices.
    - Searching for Rep A's own customer or an active product returns the expected match.
  - `MvpEndToEndTest`:
    - Full flow: Install -> Login Super Admin -> Create Rep A & Rep B -> Create Product (stock 20) -> Login Rep A -> Create Org Customer -> Add Note -> Check 360° Profile -> Create Proforma (stock still 20) -> Finalize with 10% B2B tax (stock 15) -> Render Print HTML & PDF (`%PDF-`) -> Login Admin -> Cancel Invoice (stock 20) -> Reassign & Soft-Delete Rep A -> Verify 0 orphaned customers & audit log integrity.
  - `RepoHygieneTest`: Zero `// TODO` / `FIXME` in `app/`, zero external CDN links in `app/Views/` and `assets/`, every sensitive directory contains `.htaccess` + `index.php` guard.
- **UI / E2E / Manual Checks:**
  - Inspect Admin and Sales Rep dashboards in live preview (desktop & mobile, Light & Dark, switching across the 5 palettes), test quick-access widgets and topbar search, verify zero console errors or 404 assets.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] داشبورد مدیر (آمار کل، تفکیک کانال، فروشندگان برتر با انتساب تاریخی، کمبود موجودی، فاکتورهای اخیر، ویجت دسترسی سریع) و داشبورد فروشنده (کاملاً ایزوله‌شده) پیاده‌سازی شوند.
- [x] جستجوی سریع نوار بالا با رعایت کامل RBAC روی مشتریان، فاکتورها و محصولات کار کند.
- [x] `README.md` شامل راهنمای نصب روی cPanel بدون ترمینال و چک‌لیست تست MySQL واقعی نوشته شود.
- [x] تمام فایل‌های PHP با `php -l` بدون خطا، و کل مجموعه تست‌های واحد، یکپارچگی، امنیتی و E2E صددرصد سبز باشند.
- [x] هیچ `// TODO`، `FIXME`، داده ساختگی یا CDN خارجی وجود نداشته باشد.
- [x] پیش‌نمایش زنده (Live Preview) اجرا و بررسی شده باشد.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شده و خلاصه نهایی فاز ۱ برای تأیید کاربر آماده شود.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/DashboardRepository.php`, `app/Services/SearchService.php`, `app/Controllers/{Dashboard,Search}Controller.php`, `app/Views/dashboard/{admin,sales}.php`, `app/Views/search/index.php`, `app/bootstrap.php`, `app/routes.php`, `README.md`, `tests/Integration/DashboardSearchAndGateTest.php`.
- **Test Results:** `npm run build:css` (`assets/css/app.css` `39K`, `assets/` `572K`, `vendor/` `8.3M`)؛ `php -l` روی تمام `160` فایل PHP بدون خطا؛ `tests/run.php`: `71/71` پاس (`891` assertion)؛ بررسی رندر ۱۲ مسیر دسته ۴ با `ErrorException` همگی `HTTP 200`؛ بدون `TODO`/`FIXME` یا CDN خارجی.
- **Notes / Risks:** پیش‌نمایش زنده روی `0.0.0.0:8080` از طریق `@php-wasm/node` با پایگاه داده آزمایشی SQLite موقت در `/tmp/crm-preview-root` راه‌اندازی شد تا مخزن اصلی آماده نصب تمیز روی cPanel باقی بماند.
