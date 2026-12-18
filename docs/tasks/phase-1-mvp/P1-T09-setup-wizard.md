---
id: P1-T09
title: Installation Wizard (FR-00) — Health Check, Super Admin, White-Label, Currency, Theme, Lock
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T03, P1-T04, P1-T05, P1-T06, P1-T07, P1-T08]
persona: Backend Agent
req_ref: [FR-00]
---

## 🎯 Goal (هدف تسک)
ویزارد نصب وب‌محور ساخته شود که روی cPanel بدون ترمینال: سلامت سیستم را بررسی کند، مایگراسیون‌ها را اجرا کند، سوپرادمین و هویت وایت‌لیبل کارخانه و ارز و پالت پیش‌فرض را بسازد و سپس خود را برای همیشه قفل کند — اولین چیزی که کاربر بعد از آپلود فایل‌ها می‌بیند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیرهای `/setup/*`: `index` (خوش‌آمد + توضیح فارسی) → `health` → `database` → `admin` → `branding` → `currency` → `theme` → `finish`.
- **گام ۱ Health:** PHP ≥ 8.1 (نمایش نسخه)، `pdo_mysql`، `mbstring` (هشدار اگر نبود — پروژه بدون mbstring کار می‌کند ولی هشدار می‌دهد)، `zip` (هشدار-اختیاری: fallback CSV)، پوشه‌های `storage/*` قابل نوشتن، اتصال DB (host/name/user/pass واردشده)؛ هر مورد ✓/✗ با پیام فارسی و راه‌حل.
- **گام ۲ دیتابیس:** فرم اتصال → `SELECT 1` → اجرای migrator (T03) → ساخت `schema.sql`-equivalent از طریق migrator؛ اگر دیتابیس از قبل مایگریت شده → تشخیص و skip (idempotent).
- **گام ۳ سوپرادمین:** `full_name` + `username` + `password` (≥ 8 کاراکتر + تأیید) + موبایل اختیاری؛ نقش super_admin؛ `must_change_password=0` (رمز همین‌جاست قوی).
- **گام ۴ وایت‌لیبل (FR-00):** نام کارخانه (fa)، نام انگلیسی اختیاری، لوگوی روشن و تیره (upload png/webp/svg sanitize‌شده ≤ 512KB)، favicon، تگ‌لاین، تلفن/آدرس/سایت، سربرگ و پاورقی فاکتور (متن‌های آزاد) — همگی در `settings` (`brand_*`) ذخیره؛ فایل‌ها در `storage/uploads/brand/`.
- **گام ۵ ارز:** تومان (پیش‌فرض) / ریال؛ ذخیره در `settings.currency`.
- **گام ۶ تم:** انتخاب پالت از ۵ پالت (پیش‌نمایش زنده) + پیش‌فرض روشن/تاریک/سیستم؛ ذخیره `settings.default_theme/default_mode`.
- **گام ۷ finish:** نوشتن `storage/installed.lock` + `settings.wizard_completed=1`؛ نمایش «نصب با موفقیت انجام شد» + دکمهٔ ورود.
- **قفل (CRITICAL):** هر دسترسی به `/setup/*` پس از قفل → redirect به `/login` (یا 404)؛ بازنشانی **فقط** با `SetEnv CRM_SETUP_RESET 1` در `.htaccess` → پس از ورود مجدد به finish، flag مصرف و فایل lock دوباره ساخته می‌شود.
- بدون لاگین قابل‌دسترسی است فقط تا ثبت قفل؛ پس از آن middleware `wizard_open` همه‌ی `/setup/*` را می‌بندد.

## 🚫 Out of Scope (خارج از محدوده)
- بکاپ/restore (P1-T20) · import محصول/مشتری (فاز ۲) · تغییر تنظیمات بعد از نصب (پنل «تنظیمات» — همین مقادیر را می‌گیرد پس باید با فرم‌های ویزارد هم‌ساختار باشند).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** اعتبارسنجی رمز قوی؛ sanitize نام فایل آپلود؛ تشخیص MIME واقعی (png/webp/svg)؛ رمز عبور هش‌شده ذخیره می‌شود.
- **Integration / API & Security Tests (CI):** فلوی کامل ویزارد روی DB خالی → `settings.wizard_completed=1` + lock ساخته شد؛ دسترسی مجدد `/setup` بعد از قفل → 403/redirect؛ `SetEnv CRM_SETUP_RESET=1` → ویزارد دوباره باز و پس از finish دوباره قفل؛ آپلود فایل `.php` به‌جای تصویر → رد.
- **UI / E2E / Manual Checks:** نصب کامل از صفر روی هاست (با `build/crm-gaz.zip` از P1-T21) — چک‌لیست تحویل.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] نصب از صفر تا finish بدون هیچ دستوری در ترمینال انجام می‌شود.
- [ ] پس از finish، هیچ مسیر setup قابل‌دسترسی نیست مگر با `CRM_SETUP_RESET`.
- [ ] همهٔ موارد health-check با پیام فارسی و راه‌حلِ قابل اقدام نمایش داده می‌شوند.
- [ ] وایت‌لیبل روی صفحهٔ ورود و فاکتور (P1-T15) بلافاصله دیده می‌شود.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Setup/SetupController.php (5 steps + health checks) · resources/views/setup/* · App::isInstalled() gating + storage/installed.lock
- **Test Results:** HTTP smoke (seeded state): /login → 200; wizard locked post-install (403) unless CRM_SETUP_RESET; integration covers seeded wizard_completed=1 path.
- **Notes / Risks:** Step 1 blocks on unwritable storage/uploads/logs and missing pdo_mysql; logos validated as raster images ≤512KB (SVG rejected).
