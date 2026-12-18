---
id: P1-T05
title: احراز هویت، RBAC و مدیریت کارکنان با جداسازی ردیفی
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T04]
persona: Backend/Security
req_ref: [FR-08]
---

## 🎯 Goal (هدف تسک)
ورود/خروج امن، ماتریس نقش-دسترسی و مدیریت کارکنان را پیاده کنیم با **جداسازی ردیفی واقعی در Backend/DB**: فروشنده فقط مشتریان/فاکتورهای خودش را ببیند و هر IDOR با 404 پاسخ بگیرد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **احراز هویت:**
  - `Controllers/Auth/LoginController`: `GET/POST /auth/login` (نام کاربری+رمز)، `POST /auth/logout`، `GET/POST /auth/password` (تغییر رمز با رمز فعلی).
  - Hash: `password_hash()` (argon2id در صورت در دسترس، وگرنه bcrypt) + `password_verify`.
  - Rate-limit با Throttler CI4: ۵ تلاش ناموفق/دقیقه/آی‌پی → پیام فارسی «تلاش‌ها محدود شد...».
  - `Filters/AuthFilter`: بدون session → ریدایرکت login (صفحات) یا 401 (AJAX).
  - لاگ `last_login_at`؛ غیرفعال (`active=0`) یا `deleted_at` پر → اجازه ورود ندارد.
- **RBAC:**
  - `Services/RbacService`: بارگذاری نقش + مجموعه permission های کاربر (کش فایلی با کلید `perms_user_{id}`، باطل‌سازی در تغییر نقش/دسترسی).
  - `Helpers/rbac_helper.php`: `can($user, 'customers.view.team')`, `can_any`, `can_all`.
  - `Filters/PermissionFilter`: route های `/admin/*` با `require: <permission-key>` (در Routes) → در نبود دسترسی: **404 صفحه** برای مسیرهای موجودیتی حساس و 403 برای صفحات عمومی‌تر مدیریت (سیاست دقیق: مشتری/فاکتور دیگری → 404؛ صفحه تنظیمات → 403).
  - `RbacService::scopeCustomers($builder, $user)`: super_admin بدون فیلتر؛ manager = کاربران تیم (`assigned_to` در scope کاربرانِ manager بودن فاز ۱: manager فقط تیم خودش را دارد — **تعریف تیم در فاز ۱ = مشتریانی که به خودِ manager یا reps زیرمجموعه‌اش منتسب‌اند؟** ساده‌سازی MVP: `sales_manager` مانند super_admin عمل نمی‌کند؛ manager مشتریانی با `assigned_to` در مجموعه کاربرانی با `role=sales_manager` یا reps «تیم» را می‌بیند — **تصمیم عملیاتی:** در فاز ۱ جدول تیم نداریم؛ manager فقط مشتریان خودش + reps انتساب‌شده به خودش را می‌بیند؟ این ناقص است.
  - **ساده‌سازی نهایی MVP (ثبت شد):** فیلد `users.team_leader_id` (nullable → خودش برای super_admin)؛ هر rep و manager یک `team_leader_id` دارند (seed: manager تیم‌ها را می‌سازد — **تخصیص team_leader هنگام ایجاد کارمند در همین تسک**). `scopeCustomers`: super_admin همه؛ manager → `assigned_to IN (خودش + کاربران با team_leader_id=خودش)`؛ rep → `assigned_to = خودش`. این یک سطح تیم کافی MVP است و در T06 (انتقال/بازاستقرار) استفاده می‌شود.
  - فیلتر مشابه `scopeInvoices` (از طریق `customer_id`/`created_by` عضو scope مشتریان).
  - **سیاست 404:** `CustomersController::show($id)` — اگر رکورد خارج scope باشد → `abort(404)` (نه 403) برای جلوگیری از نشت وجود.
- **مدیریت کارکنان (بخش لیست/ایجاد/ویرایش FR-08):**
  - `Controllers/Admin/StaffController` (زیر `/admin/staff`, permission `staff.manage` — فقط super_admin):
    - لیست (جدول فارسی: نام، نقش، تلفن، وضعیت، تعداد مشتریان) با Soft Delete.
    - ایجاد/ویرایش: نام، نام کاربری، تلفن، رمز موقت، نقش (۳ گزینه)، `team_leader_id` (select از کاربران فعال)، `active`.
    - غیرفعال‌سازی (`active=0`): بدون حذف رکورد.
    - **حذف/غیرفعال‌سازی نهایی مشروط به بازاستقرار → در T06** (اینجا فقط دکمه «حذف» که اگر مشتری دارد به T06 وصل شود — پیاده‌سازی کامل در T06).
  - جدول `team_leader_id` اضافه به migration — **افزودن migration جدید در همین تسک** (مهاجرت تکمیلی `add_team_leader_to_users`) نه ویرایش migration قبلی.

## 🚫 Out of Scope (خارج از محدوده)
- انتقال مشتری، بازاستقارع کارمند، لاگ ممیزی (T06).
- صفحه Roles سفارشی/ساخت نقش دلخواه (فقط ۳ نقش ثابت MVP).
- احراز هویت دومرحله‌ای، ورود با تلفن/ایمیل (خارج از محدوده کل پروژه فعلاً).

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/RbacServiceTest.php` — ساختار permission هر۳ نقش مطابق ماتریس بخش ۵ معماری؛ `can()` برای نمونه‌های مثبت/منفی.
- **Feature:** `tests/feature/AuthTest.php` — ورود موفق/ناموفق، قفل بعد از ۵ تلاش، خروج، تغییر رمز (نادرست → 422)، دسترسی بدون session → ریدایرکت/401.
- **Security (IDOR — هسته تست):** `tests/feature/RowLevelIsolationTest.php`:
  - دو فروشنده A و B و مشتریان جداگانه.
  - A روی `GET /admin/customers/{customerB}` → **404**؛ `POST /admin/customers/{id}/edit` → 404؛ `GET /ajax/search?q=...` فقط نتایج خودش.
  - A روی فاکتور B → 404.
  - manager با `team_leader_id` → مشتریان reps تیمش را می‌بیند؛ rep خارج تیم را نه.
  - super_admin همه را می‌بیند.
  - **هرگز فقط بررسی UI نیست — تست در سطح Controller/DB است.**
- **Feature:** `tests/feature/StaffCrudTest.php` — ایجاد/ویرایش/لیست؛ غیرفعال → ورود مجدد ممکن نیست؛ permission غیرمجاز (`sales_rep` وارد `/admin/staff` شود → 404/403).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ماتریس معماری با تست رد/قبول پوشش داده شده (فهرست permission ها با ماتریس یکی است).
- [ ] سناریوی IDOR در همه مسیرهای مشتری/فاکتور/جستجو سبز (404).
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
