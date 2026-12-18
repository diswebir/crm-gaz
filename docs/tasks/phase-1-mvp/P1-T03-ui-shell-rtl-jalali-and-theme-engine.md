---
id: P1-T03
title: UI Shell, RTL, Jalali & Theme Engine
phase: 1
priority: High
status: DONE
dependencies: [P1-T01]
persona: Frontend Agent
req_ref: [FR-15, FR-18]
---

## 🎯 Goal (هدف تسک)
ساخت لایه نمایش فارسی و کاملاً RTL با فونت محلی `Vazirmatn`، ابزار دقیق تبدیل تاریخ UTC به جلالی (شمسی)، فرمت‌کننده پول (تومان/ریال)، موتور تم CSS-Variable (۵ پالت رنگی × ۲ حالت روشن/تیره بدون پرش رنگی) و پوسته اصلی واکنش‌گرا (Sidebar، Topbar، پیام‌های Flash، صفحه‌بندی و صفحات خطا) به‌صورت ۱۰۰٪ آفلاین (بدون CDN).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Local Offline Assets (`assets/` & `resources/`):**
  - `package.json`: Dev-only script to compile `resources/css/input.css` -> `assets/css/app.css` via Tailwind CSS CLI (minified, committed so cPanel never needs Node).
  - Bundle **Vazirmatn** fonts locally in `assets/fonts/vazirmatn/` (`Vazirmatn-Regular.woff2`, `Medium`, `Bold`, plus `TTF` variants ready for `mPDF` in `P1-T12`).
  - Bundle **Alpine.js** locally in `assets/js/alpine.min.js`.
  - `assets/js/app.js`: Client-side theme mode/palette switcher (with `localStorage` + `matchMedia` system sync + AJAX persistence hook), RTL drawer toggle, confirm dialog helper, Persian digit display helper, numeric thousand-separator input formatter.
  - `assets/css/print.css`: Base print utilities (expanded for A4/Thermal in `P1-T12`).
- **5-Palette × 2-Mode Theme Engine (`resources/css/input.css` -> `assets/css/app.css`):**
  - CSS variables for `pistachio` (سبز پسته‌ای), `saffron` (طلایی زعفرانی), `turquoise` (فیروزه‌ای اصفهان), `slate` (سرمه‌ای کلاسیک), `charcoal` (زغالی مینیمال) under both light (`:root[data-theme="..."]`) and dark (`:root.dark[data-theme="..."]`).
  - Crisp, minimal, spacious modern aesthetic inspired by Persian confectionery/luxury craft (soft neutral surfaces, subtle borders, crisp hierarchy, tabular-nums for financial figures).
  - Inline `<script>` inside `<head>` before stylesheet paint to prevent Light/Dark flicker (FOUC).
- **Localization Utilities (`app/Core/`):**
  - `Jalali.php`: Pure PHP accurate Gregorian <-> Jalali conversion (no `intl` dependency required on cPanel; handles Jalali leap years like 1399, 1403, 1408 accurately):
    - `toJalali(string $utcDateTime, string $format = 'Y/m/d', string $tz = 'Asia/Tehran'): string`
    - `fromJalali(string $jalaliDate): ?string` (accepts `1405/09/26` or `۱۴۰۵-۹-۲۶`, validates real calendar date including Esfand 29/30 leap rule, returns `YYYY-MM-DD` or `null`)
    - `isLeapYear(int $jy): bool`
    - `currentYear(): int`
    - `membershipDuration(string $utcCreatedAt, ?string $utcNow = null): string` (e.g., `«۲ سال و ۳ ماه»`, `«۴ ماه و ۱۲ روز»`, `«۵ روز»`, `«امروز عضو شده»`).
  - `Money.php`: `format(int $amount, string $currencyCode = 'IRT', bool $withUnit = true, bool $persianDigits = true): string` (`۱,۲۵۰,۰۰۰ تومان` / `1,250,000 ریال`), `unitLabel(string $currencyCode): string`, `parse(string $input): int`.
  - `Themes.php`: Registry of the 5 allowed palettes (`slug`, `name_fa`, `preview_hex`, `accent_hex`) and validation helpers.
- **View Engine & Layouts (`app/Core/View.php`, `app/Views/`):**
  - `View.php`: Renders PHP views inside layouts with shared globals (branding, current user, theme, currency, CSRF token, flash messages, current route); strict HTML escaping via `e()`.
  - `app/Views/layouts/app.php`: `<html lang="fa" dir="rtl">`, flicker-free theme script, local CSS/JS, responsive collapsible right-hand sidebar (mobile overlay drawer), topbar (quick search input, dark/light toggle, user menu, logout POST form), white-label logo/name & favicon.
  - `app/Views/layouts/auth.php`: Clean centered card layout for login.
  - `app/Views/layouts/install.php`: Clean wizard stepper layout.
  - `app/Views/partials/`: `sidebar.php` (RBAC-aware menu items), `topbar.php`, `flash.php`, `pagination.php`, `icons.php` (crisp inline SVG icon helper — zero CDN).
  - `app/Views/errors/`: `403.php`, `404.php`, `500.php` (friendly Persian error pages).
- Verify **zero external URLs** (`https://fonts.googleapis`, `cdn.jsdelivr`, `unpkg`, etc.) in `app/Views/` and `assets/`.

## 🚫 Out of Scope (خارج از محدوده)
- No Installation Wizard form steps or DB writes (`P1-T04`).
- No login backend logic (`P1-T05`).
- No Chart.js bundle (added in Phase 2 `FR-09`).
- No final WCAG automated audit across all 10 combos (done in Phase 2/3, though initial palette colors must already have strong readable contrast).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `JalaliTest`: Known reference dates (`2024-03-20` -> `1403/01/01`, `2025-03-20` -> `1403/12/30` leap day, `2025-03-21` -> `1404/01/01`, `2026-12-17` -> `1405/09/26`); `fromJalali` rejects `1404/12/30` (non-leap) and accepts `1403/12/30` (leap); Persian digits input; UTC to `Asia/Tehran` midnight rollover; `membershipDuration` outputs for 0 days, days, months, years.
  - `MoneyTest`: Toman/Rial formatting, thousand separators, negative amounts, zero, `parse()` with commas and Persian digits.
  - `ViewTest`: Renders nested layout + section; verifies `e()` escapes `<script>alert(1)</script>`.
  - `OfflineAssetsTest`: Scans `app/Views/` and `assets/css/` to assert zero external CDN URLs (`http://`/`https://` in `<link>`/`<script>`/`@import`).
- **Integration / API & Security Tests:**
  - Requesting an unknown URL returns HTTP 404 with Persian RTL error page when `Accept: text/html`, and JSON when `Accept: application/json`.
- **UI / E2E / Manual Checks:**
  - Inspect rendered layout HTML in both Light/Dark and confirm `dir="rtl"`, `lang="fa"`, `assets/css/app.css`, `assets/js/alpine.min.js`, and Vazirmatn font files exist and are served with HTTP 200.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] تمام دارایی‌های فرانت‌اند (`app.css`، `alpine.min.js`، فونت `Vazirmatn`، آیکون‌ها) ۱۰۰٪ محلی و بدون هیچ CDN خارجی باشند.
- [x] `Jalali` تبدیل دوطرفه دقیق (شامل سال‌های کبیسه و منطقه زمانی `Asia/Tehran`) و محاسبه فارسی مدت عضویت را انجام دهد.
- [x] هر ۵ پالت رنگی × ۲ حالت روشن/تیره در `app.css` تعریف شده و اسکریپت ضد-پرش رنگی در `<head>` فعال باشد.
- [x] قالب‌های `app`، `auth`، `install` و صفحات خطای `403/404/500` به‌صورت ۱۰۰٪ فارسی و RTL آماده باشند.
- [x] هیچ `// TODO` یا placeholder وجود نداشته باشد و تمام تست‌های جدید و قبلی پاس شوند.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `package.json`, `package-lock.json`, `tailwind.config.js`, `.htaccess` (blocked `tailwind.config.js`), `resources/css/input.css`, `assets/css/app.css` (compiled 28KB minified), `assets/css/print.css`, `assets/js/app.js`, `assets/js/alpine.min.js` (55KB local), `assets/fonts/vazirmatn/*` (Regular/Medium/SemiBold/Bold `woff2` + Regular/Bold `ttf` + `OFL.txt`), `app/Core/Jalali.php`, `app/Core/Money.php`, `app/Core/Themes.php`, `app/Core/View.php`, `app/helpers.php`, `app/bootstrap.php`, `app/Views/layouts/*` (`app`, `auth`, `install`), `app/Views/partials/*` (`icons`, `theme_head`, `flash`, `pagination`, `sidebar`, `topbar`), `app/Views/errors/*` (`403`, `404`, `500`), `tests/Unit/JalaliTest.php`, `tests/Unit/MoneyAndThemesTest.php`, `tests/Unit/ViewAndOfflineAssetsTest.php`.
- **Test Results:** `npm run build:css` succeeded (28KB); `php -l` passed on all PHP files; `php tests/run.php` -> `36 passed, 0 failed, 36 total | Assertions: 342`; rendering `layouts/app` and `layouts/install` verified with strict error handler (zero warnings).
- **Notes / Risks:** `npm run build:css` must be re-run after adding new Tailwind utility classes in later tasks (`P1-T04`..`P1-T13`). `node_modules/` stays gitignored and excluded from cPanel deployment.
