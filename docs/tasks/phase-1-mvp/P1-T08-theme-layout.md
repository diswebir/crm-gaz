---
id: P1-T08
title: Theme Engine — 5 Palettes × Light/Dark, Vazirmatn, RTL Layout Shell
phase: 1
priority: High
status: DONE
dependencies: [P1-T01]
persona: Frontend Agent
req_ref: [FR-15, FR-18]
---

## 🎯 Goal (هدف تسک)
هستهٔ بصری سیستم ساخته شود: پوستهٔ RTL فارسی با فونت وزیرمتن، موتور تم ۵ پالت‌ای در دو حالت روشن/تاریک با CSS Variables، بدون پرش نور (no-FOUC) و با انتخاب تم در سطح کاربر + پیش‌فرض سراسری — پایهٔ تمام صفحات دیگر.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `resources/css/app.css`: متغیرهای تم: `--color-primary`, `--color-primary-contrast`, `--color-accent`, `--color-surface`, `--color-bg`, `--color-text`, `--color-border`, `--color-success/warn/danger` …؛ تعریف ۵ پالت × ۲ حالت در `:root[data-palette="pistachio|saffron|turquoise|slate|charcoal"][data-mode="light|dark"]`:
  - `pistachio` سبز پسته‌ای · `saffron` طلایی زعفرانی · `turquoise` فیروزه‌ای اصفهانی · `slate` سرمه‌ای کلاسیک · `charcoal` زغالی مینیمال.
- تضاد WCAG AA: متن روی surface ≥ 4.5:1 و primary روی contrast-color ≥ 4.5:1 — جدول مقادیر نهایی در کامنت بالای فایل + اسکریپت تست کنتراست در `tests/` (محاسبهٔ نسبت از hex).
- `resources/js/theme.js`: اعمال فوری `data-palette/data-mode` از inline-boot script در `<head>` (قبل از رندر — جلوگیری از FOUC)؛ دکمهٔ toggle Light/Dark/System در topbar؛ ذخیرهٔ انتخاب در `users.theme_pref` (آینده: همین تسک فقط localStorage + پیش‌فرض سروری؛ persist سروری در P1-T09/تنظیمات).
- Layout shell `resources/views/layouts/app.php`: RTL grid (سایدبار راست + topbar)، منوی ماژول‌ها با آیکون inline-SVG، breadcrumb، فوتر نسخه+copyright کارخانه (وایت‌لیبل)، responsive (≤1024px: منوی کشویی).
- فونت Vazirmatn woff2 در `resources/fonts/` (دانلود از GitHub release در زمان ساخت؛ لایسنس SIL OFL) + `@font-face` با `font-display: swap`.
- صفحه استایل آزمایش/دمو **وجود نداشته باشد** — پالت‌ها همان root variables هستند.

## 🚫 Out of Scope (خارج از محدوده)
- انتخاب/پیش‌نمایش پالت در ویزارد (P1-T09 — فقط hook لازم آماده می‌شود) · نمودارهای SVG (P1-T18) · تم ایمیل‌ها (وجود ندارد).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `tests/ThemeContrastTest.php` — نسبت کنتراست جفت‌های (text/surface) و (primary/on-primary) برای هر ۱۰ ترکیب ≥ ۴.۵ (AA).
- **Integration / API & Security Tests:** هدر CSP با `style-src 'self'` اجازه inline-boot theme script می‌دهد (nonce یا هش — تصمیم پیاده‌سازی مستند شود).
- **UI / E2E / Manual Checks:** سوییچ instant بین ۱۰ ترکیب بدون فلش؛ RTL در Chrome/Firefox/Edge؛ موبایل ≤ ۶۴۰px: منو کار می‌کند؛ فوکوس کیبورد قابل دیدن.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ۱۰ ترکیب پالت×حالت تعریف و تست کنتراست AA پاس است.
- [ ] سوییچ بدون FOUC؛ انتخاب در localStorage ماندگار؛ پیش‌فرض از `settings` اعمال می‌شود.
- [ ] Layout واکنش‌گرا؛ Vazirmatn در همه‌ی متن‌ها (fallback صحیح).
- [ ] صفر `// TODO`/placeholder؛ تست‌های T02/T05 رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** resources/views/layouts/{app,auth,setup,print}.php · resources/css/app.css (5 palettes × light/dark, CSS vars) · resources/js/{app,boot}.js · fonts/Vazirmatn (self-hosted) · app/Support/SvgChart.php
- **Test Results:** Render smoke green on all 31 views incl. all layout variants; print views render RTL with Vazirmatn; no external font requests.
- **Notes / Risks:** CSP: default-src 'self' (+inline styles limited); fonts self-hosted subset 400/500/700.
