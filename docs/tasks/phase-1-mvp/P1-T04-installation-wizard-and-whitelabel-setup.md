---
id: P1-T04
title: Installation Wizard & White-Label Setup
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T02, P1-T03]
persona: Backend Agent
req_ref: [FR-00]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی ویزارد نصب ۵ مرحله‌ای تحت وب (`FR-00`) برای نصب آسان سیستم روی cPanel بدون ترمینال (بررسی سلامت سرور و اتصال MySQL، ساخت مدیرکل، تنظیمات وایت‌لیبل و آپلود لوگو، انتخاب ارز پیش‌فرض و پالت/تم اولیه)، تولید امن فایل پیکربندی و قفل دائمی ویزارد پس از تکمیل.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Middleware (`app/Middleware/InstallGuardMiddleware.php`):**
  - If NOT installed (`!Config::isInstalled()`): allow `/install*`, `/assets/*`, `/health`; redirect all other routes to `/install`.
  - If installed (`storage/config/installed.lock` exists **or** DB `settings.app_installed === '1'` when config exists): block all `/install*` routes with HTTP `404` (Persian error page).
- **Routes (`/install`):**
  - `GET /install` -> redirect to `/install/step/1` (or current incomplete wizard step in session).
  - `GET/POST /install/step/1` — **بررسی سیستم و دیتابیس:**
    - Displays PHP version (`>= 8.1`), required/recommended extensions (`pdo`, `pdo_mysql`, `mbstring`, `json`, `openssl`, `ctype`, `session`, `fileinfo`, `gd`, `xml`, `zlib`, `zip`, `curl`), writable directories (`storage/config`, `storage/logs`, `storage/cache`, `storage/uploads`), and `.htaccess` security check.
    - DB credentials form (`host`, `port`, `database`, `username`, `password`, optional `base_path` auto-detected) — auto-prefilled from `.env` if present (for Docker/advanced compatibility).
    - Tests live PDO connection (and checks `InnoDB` / `utf8mb4` support) before proceeding; stores validated config in install session (never exposing password in HTML after submit).
  - `GET/POST /install/step/2` — **حساب مدیرکل (Super Admin):**
    - `full_name`, `username`, `email` (optional), `phone` (optional Iranian mobile), `password` (min 8 chars, strong), `password_confirmation`.
  - `GET/POST /install/step/3` — **تنظیمات وایت‌لیبل (برندینگ):**
    - `brand_name` (required, e.g. «کارخانه گز اصفهان»), `brand_tagline`, `contact_phone`, `contact_email`, `contact_address`, `invoice_header`, `invoice_footer`.
    - Optional file uploads: `logo_light`, `logo_dark` (PNG/JPG/WEBP, max 2MB), `favicon` (PNG/ICO, max 512KB) validated via `Upload` and stored in `storage/uploads/branding/`.
  - `GET/POST /install/step/4` — **واحد پول و تنظیمات پایه فاکتور:**
    - Default currency (`IRT` تومان — default / `IRR` ریال), thermal receipt default width (`80` mm — default / `58` mm).
  - `GET/POST /install/step/5` — **انتخاب رنگ و تم اولیه + تکمیل نصب:**
    - Visual selector for the 5 palettes (`pistachio` default, `saffron`, `turquoise`, `slate`, `charcoal`) + default mode (`light`, `dark`, `system`) with live preview on the page!
    - On final submit (`POST /install/complete`):
      1. Generates cryptographic 32-byte hex `APP_KEY` (`bin2hex(random_bytes(32))`) and `cron_token`.
      2. Writes `storage/config/app.php` atomically (`<?php return [...];` so even raw PHP execution prints nothing).
      3. Runs `Migrator::migrate()` and `DefaultSeeder::seed()`.
      4. Inside transaction: inserts `super_admin` user (`password_hash(..., PASSWORD_DEFAULT)`), saves all branding/currency/theme/invoice settings into `settings`, and writes `app_installed = '1'`.
      5. Writes `storage/config/installed.lock` (UTC timestamp + install fingerprint).
      6. Clears wizard session data and redirects to `/install/done` (one-time flash token) or `/login` with success message.
- **Services & Controllers:**
  - `app/Services/InstallService.php`, `app/Services/SettingService.php`, `app/Repositories/SettingRepository.php`.
  - `app/Controllers/InstallController.php`.
  - `app/Controllers/MediaController.php`: Serves `GET /media/branding/{filename}` with strict regex `^[a-f0-9]{32}\.(png|jpg|jpeg|webp|ico)$` (zero path traversal), proper `Content-Type`, `X-Content-Type-Options: nosniff`, `Cache-Control`, and `session_write_close()`.
- **CLI Reset Script (`cli/reset-install.php`):**
  - Refuses to run under non-CLI SAPI (`PHP_SAPI !== 'cli'` -> exit 1).
  - Requires `ALLOW_INSTALL_RESET=true` env flag; removes `storage/config/installed.lock` and optionally prints instructions to reset DB.
- **Views (`app/Views/install/`):** `step1.php` .. `step5.php`, with clean Persian stepper indicator and back/next buttons.

## 🚫 Out of Scope (خارج از محدوده)
- No login processing logic (`P1-T05`).
- No post-install Settings editing UI (`P1-T08`).
- No sample demo customer/product data seeding.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `InstallServiceTest`: Environment check report structure; config PHP file generation syntax (valid PHP returning expected array with 64-char hex `app_key`); rejects weak passwords and invalid palette/currency.
  - `MediaControllerTest`: Rejects path traversal (`../app.php`, `..%2F`, `.php`, unknown filenames) with 404.
- **Integration / API & Security Tests:**
  - `InstallWizardFlowTest`:
    - Uninstalled state redirects `GET /dashboard` and `GET /login` to `/install`.
    - Completing `InstallService::install()` runs migrations, creates `super_admin`, persists branding/currency/theme settings, sets `settings.app_installed = '1'`, creates `storage/config/app.php` and `installed.lock`.
    - After install, `InstallGuardMiddleware` blocks `GET /install` and `POST /install/complete` with `404` even if attacker posts valid CSRF token.
    - Re-calling `InstallService::install()` when already installed throws `ConflictException` and does NOT overwrite `APP_KEY` or admin user.
    - Uploading a fake `.png` containing `<?php echo 1;` in Step 3 is rejected.
    - `cli/reset-install.php` refuses to unlock when `ALLOW_INSTALL_RESET` is missing/false.
- **UI / E2E / Manual Checks:**
  - Walk through all 5 wizard steps in browser/preview, confirm live theme preview in step 5, confirm RTL layout and Persian error messages, confirm lock after completion.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] در حالت نصب‌نشده تمام مسیرها (جز `/install*` و `/assets/*`) به `/install` ریدایرکت شوند.
- [x] هر ۵ مرحله ویزارد (سلامت سیستم/دیتابیس با پشتیبانی `.env`، مدیرکل، وایت‌لیبل/لوگو، ارز، تم اولیه از بین ۵ پالت) به‌درستی کار کنند.
- [x] فایل `storage/config/app.php` با فرمت `<?php return [...];` و `APP_KEY` تصادفی ساخته شود و هیچ رمزعبور یا کلیدی در لاگ/HTML افشا نشود.
- [x] پس از نصب، ویزارد به‌صورت دائمی قفل شود (`404` روی `/install*`) و تنها با اسکریپت CLI و پرچم `ALLOW_INSTALL_RESET=true` بازنشانی گردد.
- [x] مسیر `/media/branding/{file}` در برابر Path Traversal و پسوندهای غیرمجاز مقاوم باشد.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/SettingRepository.php`, `app/Services/SettingService.php`, `app/Services/InstallService.php`, `app/Middleware/InstallGuardMiddleware.php`, `app/Controllers/InstallController.php`, `app/Controllers/MediaController.php`, `cli/reset-install.php`, `app/Views/install/step1.php`..`step5.php`, `app/bootstrap.php`, `app/routes.php`, `assets/css/app.css` (rebuilt), `tests/Integration/InstallWizardFlowTest.php`, `tests/Security/MediaAndInstallSecurityTest.php`, updated `tests/Unit/ViewAndOfflineAssetsTest.php` and `tests/Security/CoreMiddlewareAndUploadTest.php` for installed-state routing.
- **Test Results:** `npm run build:css` succeeded; `php -l` passed; `php tests/run.php` -> `43 passed, 0 failed, 43 total | Assertions: 407`; `cli/reset-install.php` verified to exit 1 without `ALLOW_INSTALL_RESET=true`; all 5 wizard steps rendered HTTP 200 with zero warnings and zero password leak.
- **Notes / Risks:** `InstallService::isLocked()` checks both `installed.lock` + `app.php` and the DB `settings.app_installed` flag when config exists. SQLite driver is strictly blocked during install unless `ALLOW_SQLITE_INSTALL` is explicitly set (used only in tests/local preview).
