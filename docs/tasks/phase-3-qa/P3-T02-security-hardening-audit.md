---
id: P3-T02
phase: phase-3-qa
title: Security Hardening Audit (CSRF/XSS/SQLi/Upload/Install Lock/Open Redirect)
status: DONE
depends_on: [P3-T01]
requirements: [FR-00, FR-08, FR-17, ENH-05, ENH-06]
---

# P3-T02 — ممیزی سخت‌سازی امنیتی (CSRF/XSS/SQLi/آپلود/قفل نصب/ریدایرکت باز)

## 🎯 هدف (Goal)
ممیزی فعال سطوح کلاسیک حمله روی کل اپلیکیشن — CSRF، XSS ذخیره‌شده، SQL Injection، آپلود مخرب، قفل ویزارد نصب، هدرهای امنیتی، رمزنگاری توکن‌های بات و ریدایرکت باز — و سخت‌سازی هر نقطهٔ ضعیف.

## 🔧 مشخصات فنی (Technical Spec)
- **Test file:** `tests/Security/Phase3SecurityHardeningTest.php` (HTTP dispatch + واحد).
  - *CSRF:* ارسال `POST` بدون/با توکن جعلی به مسیرهای حساس → `419`؛ پوشش سراسری `CsrfMiddleware` برای همهٔ متدهای ناامن تأیید شود.
  - *XSS:* ذخیرهٔ رشته‌های مخرب (`<script>`, `"><svg onload=...>`) در فیلدهای آزاد (یادداشت مشتری، متن/عنوان اعلان، نام برچسب) و مشاهده از زاویهٔ قربانی → فقط خروجی Escape‌شده (`e()`/`htmlspecialchars(ENT_QUOTES)`)، هرگز HTML خام.
  - *SQLi:* تلاش تزریق در `q` جستجو، فیلترهای لیست مشتریان/ممیزی و `salesperson_id` گزارش‌ها → بدون افشای دادهٔ اسکوپ دیگر و بدون خطای `500`؛ همهٔ کوئری‌ها Prepared با پارامتر بایندشده (قطعه‌های `WHERE`/`LIMIT` داخلی فقط از مقادیر `int`-clamp‌شده).
  - *Upload:* فایل PHP با پسوند تصویر/rename، فایل دوپسوندی (`shell.php.png`) و تصویر جعلی برای تصویر چک و لوگو → رد با پیام فارسی؛ اعتبارسنجی `finfo` واقعی + نام تصادفی ۳۲‌هگز.
  - *Install lock:* پس از `installed.lock`، مسیر `/install/*` پاسخ `404` بدهد.
  - *Headers:* پاسخ‌های HTTP دارای `X-Content-Type-Options: nosniff`، `X-Frame-Options: SAMEORIGIN` و `Referrer-Policy` باشند.
  - *Crypto/Logs:* توکن بات در جدول `settings` به‌صورت Plaintext ذخیره نشود (پیشوند `v1:` رمزنگاری‌شده) و در `bot_logs`/پاسخ‌ها ماسک شود.
  - *Backup traversal:* تلاش Path Traversal در دانلود/حذف/بازیابی بکاپ (`../`, انکودینگ دوگانه) → `404` و عدم نشت فایل خارج از `storage/backups`.
  - *Open redirect:* مقادیر مخرب `return_to` شامل `//evil.example`، `/\evil.example` و نویسه‌های کنترلی → ریدایرکت فقط به مسیر داخلی امن (اعتبارسنج یکپارچه در `Request::safeLocalPath()` و استفاده در `FinanceController`/`FollowupController`/`StaffController`).
  - *Announcement read receipt:* علامت‌گذاری اعلانِ هدف‌گذاری‌شده برای کاربر دیگر یا اعلان ناموجود نباید رسید بسازد یا `500` بدهد (`404`) — اصلاح `AnnouncementRepository::markRead()` با بررسی قابلیت مشاهده.
- **Escaping audit (static):** بازبینی تمام `<?= … ?>` در Views؛ خروجی‌های مجاز بدون `e()`: لیترال‌های ثابت، مقادیر `int`-cast، helperهای امن (`field_error` که خودش Escape می‌کند) و `$content` چیدمان.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تست‌های CSRF/XSS/SQLi/Upload/قفل نصب/هدرها/Traversal/Open Redirect پاس شوند.
- [ ] اصلاحیه‌های `safeLocalPath` و رسیدخوانی اعلان (در صورت نیاز) اعمال و تست رگرسیون آن‌ها ثبت شود.
- [ ] هیچ `TODO`/`FIXME`/CDN خارجی در خروجی نهایی اسکن نشود.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `tests/Security/Phase3SecurityHardeningTest.php (new, 6 tests / 77 asserts)`
  - `app/Core/Request.php (safeLocalPath() open-redirect validator + referer backslash guard)`
  - `app/Controllers/{Finance,Followup,Staff}Controller.php (return_to via safeLocalPath)`
  - `app/Repositories/AnnouncementRepository.php + app/Controllers/AnnouncementController.php (markRead visibility-checked, bool/404)`
- **Test Results:**
  - P3-T02 subscriber: 6/6 passed (77 asserts) — CSRF 419 matrix, stored-XSS escaping, SQLi probes scoped, upload safety, install lock, security headers, bot-token encryption, backup traversal, open redirect, read-receipt hardening.
