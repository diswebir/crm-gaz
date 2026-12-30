---
id: P1-T06
title: Authentication & Session Security — Login, CSRF, Rate Limiting, Audit Hook
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T03, P1-T05]
persona: Security Agent
req_ref: [FR-08, ENH-05]
---

## 🎯 Goal (هدف تسک)
پایهٔ احراز هویت امن ساخته شود: ورود/خروج با bcrypt، جلسات سخت‌گیرانه، CSRF فراگیر، محدودیت نرخ تلاش لاگین، و اولین hook برای ثبت Audit Log — بدون این تسک هیچ ماژول دیگری نباید در دسترس باشد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `app/Core/Auth.php`: `attempt(username, password): ?User` (کشف حساب با `username`؛ `password_verify`)، `login()` با `session_regenerate_id(true)` + ذخیرهٔ `user_id`, `role`, `login_at`؛ `logout()`؛ `user(): ?User`.
- `app/Core/Session.php`: کوکی `httponly`, `samesite=Lax`, `secure` در HTTPS؛ نام سفارشی سشن؛ GC پیش‌فرض.
- CSRF: `csrf_token()` per-session + `csrf_field()` + middleware اعتبارسنجی در همهٔ POST (متن خطا فارسی؛ توکن اشتباه → 403).
- Rate limiting لاگین: شمارش تلاش ناموفق per IP+username در جدول `settings`-مانند یا فایل `storage/logs/login-attempts.json`؛ ۵ تلاش ناموفق متوالی → قفل ۱۵ دقیقه‌ای + ورود audit (`auth.locked`).
- `app/Support/Audit.php::log(action, entityType, entityId, meta=[])`: درج در `audit_logs` (user_id, ip, ua کوتاه‌شده, created_at UTC) — **append-only**؛ هیچ route برای ویرایش/حذف وجود ندارد (ENH-05).
- صفحات: `/login` (فرم فارسی RTL با لوگوی وایت‌لیبل اگر تنظیم شده)، `/logout`؛ ریدایرکت کاربران لاگین به `/dashboard`.
- پیام‌های خطا عمومی («نام کاربری یا رمز عبور اشتباه است») — افشای وجود/عدم وجود کاربر ممنوع.
- تغییر رمز برای اولین لاگین super_admin از ویزارد (فرس اول) اختیاری؛ تغییر رمز معمولی از پنل کاربر.

## 🚫 Out of Scope (خارج از محدوده)
- RBAC/مجوزها و middleware نقش (P1-T07) · بازیابی رمز با ایمیل (نیاز به SMTP — خارج از دامنه) · 2FA (فاز ۳ بررسی).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `password_hash/verify`؛ تولید/تطبیق CSRF؛ منطق قفل ۱۵ دقیقه‌ای (تزریق زمان)؛ `e()` روی ورودی ترکیبی فارسی/HTML.
- **Integration / API & Security Tests (CI):** ۵ تلاش ناموفق → تلاش ششم قبل از انقضا → 403/پیام قفل؛ CSRF اشتباه → 403؛ بعد از `session_regenerate_id` شناسه تغییر می‌کند؛ درخواست POST بدون لاگین → redirect به `/login`.
- **UI / E2E / Manual Checks:** لاگین/خروج دستی؛ بازکردن `/dashboard` بدون ورود → redirect.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] لاگین/خروج کامل و CSRF روی همهٔ فرم‌ها فعال است (تست منفی پاس).
- [ ] قفل بعد از ۵ تلاش و audit ثبت `auth.locked` دیده می‌شود.
- [ ] هیچ رمز/توکن کاربر یا سشن در لاگ‌ها ثبت نمی‌شود.
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Core/{Auth,Session,Csrf}.php · app/Modules/Auth/AuthController.php · resources/views/auth/*
- **Test Results:** HTTP smoke: bad password handled (200/302, no 500); correct login → 302; CSRF token present on forms and enforced globally (403 otherwise); render login OK.
- **Notes / Risks:** Auth::login() nulls the static user cache — raw $_SESSION injection in tests left a stale cache; integration test now uses Auth::login(). Rate limiting: IP+username lock files in storage/logs (file-based, no DB needed).
