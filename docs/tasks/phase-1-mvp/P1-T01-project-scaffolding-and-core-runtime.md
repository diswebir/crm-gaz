---
id: P1-T01
title: Project Scaffolding & Core Runtime
phase: 1
priority: Critical
status: DONE
dependencies: []
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
ایجاد اسکلت استاندارد، امن و سازگار با cPanel بدون ترمینال (Front Controller، مسیریابی مستقل از `BASE_PATH`، مدیریت پیکربندی، امنیت نشست/CSRF/رمزنگاری، اعتبارسنجی ایرانی و زیرساخت اجرای تست‌ها) تا تمام ماژول‌های بعدی روی یک هسته تمیز و قابل تست بنا شوند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Root & cPanel Hardening:**
  - `index.php`: Minimal front controller delegating to `app/bootstrap.php`.
  - `.htaccess`: Rewrite non-file/non-directory requests to `index.php`; disable directory listing (`Options -Indexes`); deny direct access to dotfiles (`.env`, `.git`), `app/`, `database/`, `storage/`, `cli/`, `cron/`, `vendor/`, `docs/`, `tests/`, `resources/`.
  - Protective `.htaccess` (`Require all denied` / `Deny from all` for Apache 2.2/2.4 compatibility) and `index.php` (`http_response_code(403); exit;`) stubs inside sensitive directories (`app/`, `storage/`, `database/`, `cli/`, `cron/`, `vendor/`, `docs/`, `tests/`).
  - `.gitignore` (excluding `storage/config/app.php`, `storage/config/installed.lock`, `storage/logs/*.log`, `storage/cache/*`, `storage/uploads/*`, `storage/backups/*`, `node_modules/`, `.env`, local PHP test binaries outside repo).
  - `.env.example` (optional DB/app keys template).
- **Core Runtime (`app/Core/`):**
  - `Autoloader.php`: PSR-4 autoloader mapping `App\` -> `app/` (no Composer required on cPanel).
  - `App.php`: Minimal DI/service container and request dispatch lifecycle.
  - `Config.php`: Loads `storage/config/app.php` (if present) + optional `.env` parser + safe `get()` / `isInstalled()` helpers + automatic `BASE_PATH` resolution (supporting root, subdomain, and subfolder).
  - `Request.php`: HTTP method (with `_method` override for POST forms), normalized URI path stripped of `BASE_PATH`, query/post/json input, uploaded files, client IP (proxy-safe), `wantsJson()`, `isAjax()`.
  - `Response.php`: `html()`, `json()`, `redirect()`, `file()`, `error()` helpers, status codes, headers, `send()`.
  - `Router.php`: Supports `GET`/`POST`/`PUT`/`PATCH`/`DELETE`, route parameters (`{id}`), route groups with prefixes and middleware pipeline.
  - `Session.php`: Secure session startup (`HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS, `use_strict_mode=1`), `regenerate()`, `get/set/forget/flash/getFlash/old`, and `release()` (`session_write_close()`) for concurrency on heavy endpoints.
  - `Csrf.php`: Random token generation (`random_bytes(32)`), `hash_equals()` validation, HTML hidden input helper.
  - `Crypto.php`: Authenticated encryption using `AES-256-GCM` with `APP_KEY` and random 12-byte IV + 16-byte auth tag (base64 payload); throws on tampered ciphertext or wrong key.
  - `Digits.php`: Convert Persian (`۰-۹`) and Arabic (`٠-٩`) digits to Latin and vice versa; normalize Iranian mobile numbers (`+989...`, `00989...`, `989...`, `9...` -> `09xxxxxxxxx`).
  - `Validator.php`: Required, string length, integer/numeric/min/max/between, email, in-list, `iran_mobile`, `iran_national_id` (10-digit checksum validation, rejecting repeated-digit patterns like `0000000000` / `1111111111`), `iran_postal_code` (10 digits), `sayadi_id` (16 digits), returning Persian error messages keyed by field.
  - `RateLimiter.php`: File-based sliding/fixed-window rate limiter under `storage/cache/ratelimit/` with `flock()` safety (`hit()`, `tooManyAttempts()`, `availableIn()`, `clear()`).
  - `Logger.php`: Daily log writer to `storage/logs/app-YYYY-MM-DD.log` with severity levels and JSON context (never logging passwords/secrets).
  - `Upload.php`: Strict upload validator checking PHP upload error code, max size, allowed extension, real MIME via `finfo_file()`, and `getimagesize()` for images; stores under randomized `bin2hex(random_bytes(16)).ext`.
  - `Exceptions/`: `HttpException`, `ValidationException`, `AuthorizationException`, `NotFoundException`, `ConflictException`.
  - `app/helpers.php`: Global minimal helpers (`e()`, `url()`, `asset()`, `csrf_field()`, `csrf_token()`, `old()`, `config()`, `now_utc()`).
- **Base Middleware (`app/Middleware/`):**
  - `SecurityHeadersMiddleware.php`: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`.
  - `CsrfMiddleware.php`: Verifies CSRF token on state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`) via form field `_token` or header `X-CSRF-TOKEN`.
  - `RateLimitMiddleware.php`: Configurable max attempts & decay seconds returning `429` JSON/HTML.
- **Bootstrap & Test Harness:**
  - `app/bootstrap.php`, `app/routes.php` (temporary `/health` JSON route until wizard/auth routes arrive).
  - `tests/bootstrap.php`, `tests/TestCase.php`, `tests/run.php` (lightweight PHPUnit-compatible runner or PHPUnit PHAR if fetched — zero Packagist dependency, crisp pass/fail summary and exit code 1 on failure).
  - Verify `php -l` passes on all created `.php` files.

## 🚫 Out of Scope (خارج از محدوده)
- No database connection or SQL migrations (handled in `P1-T02`).
- No UI templates, Tailwind compilation, or Jalali formatter (handled in `P1-T03`).
- No Installation Wizard or Authentication flows (handled in `P1-T04` / `P1-T05`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `DigitsTest`: Persian/Arabic digit conversion; mobile normalization across all common Iranian formats.
  - `ValidatorTest`: Valid/invalid Iranian National IDs (including `0000000000`, `1111111111`, short, wrong check digit, Persian digits); mobile; postal code; required/min/max/in-list; Persian error messages.
  - `CryptoTest`: Round-trip encrypt/decrypt; different ciphertext per call (unique IV); tampered tag/ciphertext/wrong key throws exception.
  - `RouterTest`: Static and `{id}` parameterized routes, middleware ordering, 404/405 handling, subfolder `BASE_PATH` stripping.
  - `CsrfTest` & `RateLimiterTest`: Token validation, mismatch failure, limit exceeded blocking and clear.
- **Integration / API & Security Tests:**
  - Verify `CsrfMiddleware` rejects POST without valid token (419/403) and accepts valid `_token` or `X-CSRF-TOKEN`.
  - Verify `SecurityHeadersMiddleware` sets expected security headers.
  - Verify `Upload` rejects disallowed extensions (`.php`, `.phtml`, `.svg`), MIME mismatch (`.php` renamed to `.png`), and oversized files.
  - Verify `Config::isInstalled()` returns `false` when lock file is absent.
- **UI / E2E / Manual Checks:**
  - Run `GET /health` against local PHP server and confirm JSON `{ "ok": true, ... }` response with security headers.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] اسکلت پوشه‌ها، `index.php` ریشه و `.htaccess`های محافظتی مطابق `docs/00_ARCHITECTURE.md` ایجاد شده و با نصب در زیرپوشه (`BASE_PATH`) سازگار باشند.
- [x] تمام کلاس‌های هسته (`Autoloader`, `Router`, `Request`, `Response`, `Config`, `Session`, `Csrf`, `Crypto`, `Digits`, `Validator`, `RateLimiter`, `Logger`, `Upload`) بدون خطای سینتکس و بدون وابستگی خارجی کار کنند.
- [x] هیچ `// TODO`، placeholder یا کد ناتمام وجود نداشته باشد و تمام فایل‌های PHP با `php -l` بدون خطا باشند.
- [x] تمام تست‌های واحد و امنیتی جدید پاس شوند.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `index.php`, `.htaccess`, `.gitignore`, `.env.example`, `.htaccess` & `index.php` guards across `app/`, `database/`, `storage/`, `cli/`, `cron/`, `vendor/`, `docs/`, `tests/`, `resources/`, `storage/uploads/.htaccess`, `app/Core/*` (including `Exceptions/*`), `app/Middleware/*`, `app/helpers.php`, `app/bootstrap.php`, `app/routes.php`, `tests/bootstrap.php`, `tests/TestCase.php`, `tests/run.php`, `tests/Unit/*`, `tests/Security/CoreMiddlewareAndUploadTest.php`.
- **Test Results:** `php -l` passed across all PHP files; `php tests/run.php` -> `19 passed, 0 failed, 19 total | Assertions: 114`.
- **Notes / Risks:** Local sandbox PHP 8.3.33 runtime provisioned outside repo via `@php-wasm/node` (`/home/user/.local/bin/php`). `SecurityHeadersMiddleware` defaults to `X-Frame-Options: SAMEORIGIN` and only omits it when `ALLOW_IFRAME_PREVIEW=true` is explicitly set for preview iframes.
