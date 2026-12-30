---
id: P2
title: FR-14 Installment & Sayadi Check Management — plans + checks + due alerts + images
phase: 2
priority: High
status: DONE
dependencies: []
persona: Backend Agent
req_ref: [FR-14]
---

## 🎯 Goal (هدف تسک)
مدیریت کامل فروش قسطی و چک‌های صیادی: پلن اقساط (پیش‌پرداخت، تعداد، سررسیدهای جلالی) و چک (شناسه صیادی با اعتبارسنجی ساختاری ۱۶ رقمی (تطبیق واقعاً از طریق پیچک بانک مرکزی انجام می‌شود؛ الگوریتم چک‌سام عمومی موجود نیست)، سریال، بانک، شعبه، مبلغ، صادرکننده، سررسید، وضعیت pending/cleared/bounced/returned + تصویر چک).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0009_finance.sql`: `installment_plans(id, customer_id FK, invoice_id NULL FK, down_payment BIGINT, installment_count INT, total BIGINT, note, created_at)` + `installments(id, plan_id FK, seq INT, amount BIGINT, due_jalali_ym VARCHAR(7), due_date DATE, status ENUM('pending','paid','overdue'), paid_at NULL)` + `checks(id, customer_id FK, invoice_id NULL FK, sayadi_id VARCHAR(16) NULL, serial VARCHAR(30), bank VARCHAR(60), branch VARCHAR(60), amount BIGINT, issuer VARCHAR(150), due_date DATE, status ENUM('pending','cleared','bounced','returned'), image VARCHAR(255), note, created_at, updated_at)` + indexes.
- UI: منوی «اقساط و چک» (`/finance/installments`, `/finance/checks`) فقط مدیر/ادمین + مالکیت مشتری scoped برای rep؛ تغییر وضعیت با audit (`check.status`, `installment.status`).
- تصویر چک: همان مسیر امنی uploads (raster only)؛ نمایش در جزئیات.
- پروفایل ۳۶۰: تب «اقساط و چک» (لیست + دکمهٔ وضعیت).
- اعتبارساختاری صیادی: ۱۶ رقم ASCII پس از نرمال‌سازی (فارسی/عربی→ASCII) + پیام فارسی در نبود تطبیق واقعی؛ تطبیق آنلاین خارج از محدوده (نیازمند سامانهٔ بانک مرکزی).

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** اعتبارساختاری صیادی (طول/ارقام/نویز)؛ تبدیل سررسید جلالی↔میلادی.
- **Integration:** ساخت پلن + گذار وضعیت‌ها؛ تصویر نمادین در فیxture.
- **UI:** صفحات و تب پروفایل.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] شناسهٔ صیادی نامعتبر رد می‌شود؛ وضعیت‌ها با audit ثبت می‌شوند.
- [ ] سررسیدها در تاریخ جلالی نمایش داده می‌شوند؛ فیلتر «این هفته» کار می‌کند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
  - `app/Modules/Finance/FinanceController.php` (new): صفحات اقساط/چک + ثبت + تغییر وضعیت + `profileSnapshot()` برای پروفایل ۳۶۰
  - `app/Support/Sayadi.php` (new): اعتبارسنجی ساختاری ۱۶ رقمی (نرمال‌سازی ارقام فارسی/عربی) — بدون چک‌سام جعلی
  - `database/migrations/0013_finance_perm.sql` (new): پرمیشن `finance.manage` برای sales_manager (+super_admin ضمنی)
  - `app/Support/Jalali.php`: کمک‌تابع `dateOnly()` برای ستون‌های DATE بدون محاسبهٔ زمانی
  - `app/Support/AuditActions.php`: برچسب‌های فارسی رخدادهای مالی جدید
  - `resources/views/finance/installments/{index,create}.php`، `resources/views/finance/checks/{index,create}.php` (new)
  - `resources/views/customers/show.php`: پنل «اقساط و چک‌های اخیر» (فقط finance.manage)
  - `resources/views/layouts/app.php`: آیتم منوی «اقساط و چک» (فقط finance.manage)
  - `app/routes.php`: ۸ مسیر جدید `/finance/...`
  - `uploads/checks/.gitkeep` + مجوز `uploads/checks/` در .gitignore
  - `tests/{render,http,integration}.php`: فیxtureها + دود SMOKE (§7e: ثبت چک صیادی، رد شناسهٔ ۱۵ رقمی، گردش ۳ قسطی) + تأیید پرمیشن در یکپارچگی
- **Test Results:** CI سبز — run 52749854288 («Migrate + render + HTTP smoke» ✓ و «PHP syntax & JS syntax» ✓)، کامیت `c020ade`.
- **Notes / Risks:**
  - تفسیر «منوی فقط مدیر/ادمین» در مشخصات به‌صورت سخت‌گیرانه پیاده شد: **کل** ماژول مالی پشت `finance.manage` است؛ نمای rep به مالکیت مشتری اسکوپ می‌شود (defense-in-depth) حتی فقط مدیر دسترسی دارد.
  - سررسیدهای گذشته با بازدید صفحهٔ اقساط (و آمادهٔ اتصال به کران FR-17) به «overdue» فلگ می‌شوند.
  - تطبیق واقعی صیادی (وضعیت اعتبار صادرکننده) خارج از محدوده است و از طریق سامانهٔ پیچک بانک مرکزی انجام می‌شود (پیامک `1*1*<id>` به 701701 یا `*717*4#`).
  - تصویر چک فقط PNG/JPEG/WEBP ≤ 2MB؛ بدون اجرا شدن PHP در پوشهٔ uploads (htaccess).
