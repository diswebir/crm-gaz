---
id: P1-T04
title: ویزارد نصب آسان و White-Label (FR-00)
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T02, P1-T03]
persona: Backend/Frontend
req_ref: [FR-00]
---

## 🎯 Goal (هدف تسک)
ویزارد نصب وب‌محور بسازیم که بدون هیچ دسترسی ترمینال، سیستم را از صفر راه‌اندازی کند: بررسی سلامت → اجرای خودکار مهاجرت‌ها → ساخت Super Admin → تنظیمات White-Label → ارز → تم اولیه، و سپس **برای همیشه قفل شود** (بازنشانی فقط با `WIZARD_RESET=1` در `.env`).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیرها (گروه `/install`، فیلتر `installed`):
  - `GET /install` — اگر نصب‌شده → ریدایرکت `/admin`؛ وگرنه شروع ویزارد.
  - `POST /install/health` (یا step در همان صفحه): چک‌ها — نسخه PHP (حداقل ثبت‌شده در T01)، اکستنشن‌های لازم (از `tools/check-env.php`)، اتصال DB (با `.env`)، قابل‌نوشتن بودن `writable/`، نبودِ `installed_at`.
  - `POST /install/schema` — اجرای `InstallerService::runPendingMigrations()` + seed ها؛ گزارش تعداد migration های اجراشده به فارسی.
  - `POST /install/admin` — ساخت Super Admin: نام، نام کاربری، رمز (تأیید + حداقل ۸ کاراکتر)، تلفن `09...` (اعتبارسنجی).
  - `POST /install/brand` — White-Label: نام کارخانه/برند، شعار، تلفن، آدرس، ایمیل، هدر/فوتر فاکتور، آپلود لوگوی روشن/تیره/ favicon (فقط تصویر، MIME واقعی، ≤ ۱MB، نام تصادفی در `writable/uploads/branding/`).
  - `POST /install/finish` — ارز (`toman|rial`)، درصد مالیات پیش‌فرض، انتخاب یکی از ۵ تم + حالت روشن/تیره → ثبت همه در `settings` + `installed_at=now UTC` → ریدایرکت `/auth/login`.
- **قفل:** فیلتر `app/Filters/InstalledFilter.php` — اگر `installed_at` خالی باشد همه مسیرهای `/admin` و `/auth` به `/install` ریدایرکت شوند؛ اگر پر باشد، همه `/install*` به `/admin` (پاسخ 302 + لاگ). بازنشانی: فقط وقتی `env('WIZARD_RESET')==='1'` باشد (سند در راهنمای استقرار: ویرایش `.env` در File Manager).
- UI: مراحل فارسی RTL با progress (۵ گام)، اعتبارسنجی سمت سرور + پیام‌های خطای فارسی، دکمه «تست اتصال» در گام سلامت، خروجی کامل جدول چک‌ها (✓/✗ + راهنمای رفع مشکل).
- `Services/SettingsService.php`: خواندن/نوشتن کش‌شده تنظیمات (`settings` + کش فایلی + باطل‌سازی هنگام نوشتن) — از همین تسک عمومی است.
- امنیت: CSRF در همه فرم‌ها؛ rate-limit ساده روی POST های ویزارد (Throttler)؛ بررسی مجدد `installed_at` داخل هر POST (محافظ در برابر race).

## 🚫 Out of Scope (خارج از محدوده)
- صفحات لاگین/داشبورد (T05/T12).
- ویرایش تنظیمات بعد از نصب (صفحه Settings ادمین — در T12/T05 به‌صورت حداقلی یا فاز ۲؛ **نکته:** تغییر لوگو/تم بعد از نصب در Scope فاز ۱ نیست مگر در تسک داشبورد).
- بازیابی رمز Super Admin با CLI (در سند راهنما فقط env flag).

## 🧪 Test Plan (استراتژی تست)
- **Feature (گردش کامل):** `tests/feature/InstallWizardTest.php`:
  1. DB خالی → `GET /admin` ریدایرکت به `/install`.
  2. چک سلامت روی محیط تست موفق است.
  3. schema → تعداد migration ها = کل؛ اجرای دوباره = صفر جدید.
  4. ساخت admin با داده معتبر → 201/302؛ رمز ضعیف → 422 با پیام فارسی؛ نام‌کاربری تکراری → 422.
  5. brand + finish → `installed_at` ست شد؛ `GET /install` بعدی → ریدایرکت `/admin`.
  6. `GET /admin` حالا به `/auth/login` (نیازمند لاگین) — نه ریدایرکت ویزارد.
- **Security:** `tests/feature/InstallLockTest.php` — بعد از نصب، `POST /install/finish` مجدد → 404/redirect و **بدون تغییر settings**؛ با `WIZARD_RESET=1` در env تست → دوباره باز می‌شود.
- **Unit:** `tests/unit/SettingsServiceTest.php` — نوشتن/خواندن/کش/باطل‌سازی.
- **Unit:** `tests/unit/UploadValidationTest.php` — پذیرش PNG/JPG واقعی، رد PHP با پسوند جعلی، رد حجم > 1MB.
- **دستی (دروازه):** طی کامل ویزارد در مرورگر + آپلود لوگو + مشاهده تم انتخابی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] نصب کامل فقط با File Manager + مرورگر ممکن است (بدون CLI) — راستی‌آزمایی در T13 با بسته واقعی.
- [ ] قفل ویزارد و بازنشانی با env flag در تست سبز است.
- [ ] همه پیام‌های UI فارسی RTL؛ اعتبارسنجی‌ها سمت سرور.
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
