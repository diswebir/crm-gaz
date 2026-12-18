---
id: P1-T21
title: Final Packaging — crm-gaz.zip for cPanel + Persian Install Guide + Delivery Checklist
phase: 1
priority: High
status: DONE
dependencies: [P1-T01, P1-T02, P1-T03, P1-T04, P1-T05, P1-T06, P1-T07, P1-T08, P1-T09, P1-T10, P1-T11, P1-T12, P1-T13, P1-T14, P1-T15, P1-T16, P1-T17, P1-T18, P1-T19, P1-T20]
persona: DevOps Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
خروجی نهایی فاز ۱ به‌صورت یک فایل ZIP تمیز برای آپلود مستقیم روی cPanel ساخته شود و راهنمای نصب فارسی گام‌به‌گام + چک‌لیست تحویل نوشته شود تا نصب توسط هر ادمین بدون دانش فنی انجام شود.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `build/build-zip.sh`: ساخت `dist/crm-gaz.zip` از گیت (`git archive`): شامل کد/assets/fonts/migrations؛ **بدون**: `.git`, `node_modules`, `tests/` و `docs/tasks/` (اختیاری: docs کلی حذف می‌شود)، `storage/logs/*`, `storage/uploads/*` (با `.keep`), `config/config.php` (در گیت نیست)، `dist/`.
- داخل ZIP: اسکلت آمادهٔ cPanel — `public/` هم‌سطح (index.php + assets) قابل آپلود در `public_html/` + پوشهٔ `app/` هم‌سطح با دستورالعمل دو حالت نصب (docroot = پوشهٔ اپ با `.htaccess` pivot، یا docroot = public و مابقی بالاتر از public_html) — حالت پیش‌فرض: **آپلود کل ZIP در `public_html/` و rename به پوشهٔ دلخواه** با `.htaccess` سختگیرانه فعال.
- `README.md` (فارسی): پیش‌نیازها (PHP ≥ 8.1 + pdo_mysql + zip اختیاری)، مراحل: ① ساخت DB و user در MySQL Databases، ② آپلود و Extract در File Manager، ③ تنظیم permission پوشه‌های `storage/*` (755/775)، ④ باز کردن آدرس و طی ویزارد، ⑤ اولین لاگین + تغییر رمز، ⑥ بکاپ اولیه، ⑦ فعال‌سازی SSL (Let's Encrypt در cPanel) + HTTPS redirect، ⑧ بازیابی ویزارد با `SetEnv CRM_SETUP_RESET 1`، ⑨ ساختار پوشه‌ها و محل لاگ‌ها، ⑩ حل مشکلات رایج (صفحهٔ سفید → error_log، 500 → .htaccess rewrite، خطای اتصال DB).
- `docs/DELIVERY-PHASE-1.md`: چک‌لیست تحویل (نصب تمیز روی cPanel واقعی + سناریوهای تست دستی: لاگین ۲ نقش، صدور فاکتور همزمان، چاپ A4/فیش، بکاپ و restore، تست ENH-03) + لیست شناخته)شده‌ها (Known caveats).
- تست نهایی CI سبز + گزارش تعداد فایل‌ها/حجم ZIP در Execution Log.

## 🚫 Out of Scope (خارج از محدوده)
- نصب واقعی روی هاست کاربر (کاربر انجام می‌دهد؛ ما چک‌لیست می‌دهیم) · Docker (فاز ۲ اختیاری) · ارسال ایمیل اطلاع‌رسانی.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** n/a.
- **Integration / API & Security Tests (CI):** بعد از build: unzip در دایرکتوری موقت → ساختار چک شود (هیچ فایل ممنوعه نیست؛ `config/config.php` غایب)؛ `php -l` همهٔ فایل‌ها از بسته؛ smoke: `index.php` در دسترس و ویزارد پاسخ 200 (php-wasm برای smoke منطقی کافی نیست — بررسی فقط ساختاری + CI green).
- **UI / E2E / Manual Checks:** تست واقعی روی هاست کاربر طبق `DELIVERY-PHASE-1.md`.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] `dist/crm-gaz.zip` بدون فایل حساس ساخته می‌شود و ساختارش طبق قالب cPanel است.
- [ ] README فارسی کامل و چک‌لیست تحویل آماده است؛ نصب مرحله‌ای روی هاست قابل اجراست.
- [ ] CI روی commit نهایی سبز است؛ `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز (همهٔ P1-T* = DONE).
- [ ] صفر `// TODO`/placeholder باقی‌مانده.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** build/build-zip.sh (git archive HEAD + verify) · README.md (Persian install guide) · docs/DELIVERY-PHASE-1.md (manual real-host checklist + known caveats) · dist/crm-gaz.zip (149 files, 421K, gitignored)
- **Test Results:** Zip build verified locally: all required files present; forbidden content absent; CI green on this branch (all jobs).
- **Notes / Risks:** ZIP never contains config.php/tests/docs/.git; cPanel install is a manual owner step (checklist provided); cron backups are phase 2.
