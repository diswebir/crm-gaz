---
id: P1-T03
title: موتور تم — ۵ پالت رنگی × روشن/تیره
phase: 1
priority: High
status: TODO
dependencies: [P1-T01]
persona: Frontend
req_ref: [FR-15, FR-18]
---

## 🎯 Goal (هدف تسک)
موتور تم مبتنی بر CSS Variables بسازیم: ۵ پالت فارسی (سبز پسته‌ای، طلایی زعفرانی، فیروزه‌ای اصفهانی، سرمه‌ای کلاسیک، زغالی مینیمال) × ۲ حالت روشن/تیره، بدون پرش اولیه (no-flash) و با کنتراست WCAG-AA، که ویزارد نصب (T04) و همه صفحات از آن استفاده کنند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `resources/css/` یا معادل در pipeline Tailwind T01:
  - `themes.css`: طراحی توکن‌ها — ثابت‌ها: `--bg, --surface, --border, --text, --text-muted, --primary, --primary-contrast, --accent, --success, --warning, `--danger`, --sidebar-bg, --sidebar-text` برای هر ترکیب:
    `[data-theme="pistachio|saffron|turquoise|royal|charcoal"]` × `[data-mode="light|dark"]`.
  - هر ۵ پالت: پالت‌های پیشنهادی متناسب با هویت گز/ایرانی؛ مقادیر با کنتراست ≥ 4.5:1 متن اصلی و ≥ 3:1 آیکن/دکمه (مستندسازی نسبت‌ها در `docs/` یا کامنت فایل).
- رفتار:
  - اسکریپت inline در `<head>` (بخش `app/Views/layout/head_no_flash.php`): خواندن `mode` و `theme` از `localStorage` + cookie سمت سرور (`crm_mode`, `crm_theme`) **قبل از رندر** و ست کردن attribute روی `<html>` — بدون فلش سفید/سیاه.
  - کامپوننت Toggle در layout: روشن/تیره/سیستم (سه‌حالتی) + سلکتور ۵ پالت (پیش‌نمایش رنگ)؛ ذخیره هم‌زمان cookie (برای SSR) و `localStorage` (برای سرعت).
  - تنظیمات کاربر در DB (`users` فیلدهای theme/mode ندارد — فاز ۱: سراسری از طریق cookie + تنظیمات `settings` پیش‌فرض؛ تخصیص per-user در فاز ۲).
- قالب `app/Views/layout/` (بخش T12 یا همین تسک؟ — **در T01 فقط پوشه**؛ اینجا): ساختار پایه `base.php` با sidebar فارسی، header، flash messages، RTL (`<html lang="fa" dir="rtl">`)، لینک `app.css`، فونت وزیرمتن (`font-family: Vazirmatn`).
- کلاس‌های Tailwind با پریفیکس تم (نحوه اتصال در `tools/build-css.sh` از T01) — مثلاً `bg-surface text-ink` از توکن‌ها.
- تست کنتراست: اسکریپت `tools/check-contrast.php` (محاسبه نسبت WCAG برای جفت‌های متن/پس‌زمینه هر ۱۰ ترکیب) — اجرایی در تست.

## 🚫 Out of Scope (خارج از محدوده)
- صفحات ادمین/منوی کامل (T05+ از `base.php` استفاده می‌کنند).
- انتخاب تم در ویزارد نصب (T04 فقط مقداردهی اولیه؛ اینجا فقط مکانیزم).
- تم per-user در DB، سفارشی‌سازی رنگ دلخواه (خارج از محدوده کل پروژه فعلاً).

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/ThemeTokensTest.php` — پارسر `themes.css`: برای هر ۱۰ ترکیب وجود همه توکن‌های اجباری؛ فرمت hex/rgb معتبر.
- **Unit:** `tests/unit/ContrastTest.php` — فراخوانی منطق `tools/check-contrast.php`: هر ۱۰ ترکیب حداقل AA برای متن اصلی (4.5) و متن بزرگ/آیکن (3.0)؛ در صورت شکست، نام توکن مقصر.
- **Integration:** `tests/unit/BaseLayoutTest.php` — رندر `base.php` با Requester: خروجی شامل `dir="rtl"`, `lang="fa"`, اسکریپت no-flash، لینک CSS، و بدون `undefined`/`{{` باقی‌مانده.
- **دستی (دروازه):** بازدید صفحه در مرورگر: سوییچ تم بدون فلش و پایداری پس از refresh.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ۱۰ ترکیب تم × حالت موجود و سبز در تست کنتراست.
- [ ] `php tests/run.php` سبز؛ `tools/build-css.sh` خروجی معتبر می‌دهد.
- [ ] صفحه‌ای با `base.php`: RTL کامل، فونت وزیرمتن، بدون فلش، toggle سه‌حالتی کارآمد.
- [ ] هیچ placeholder/TODO.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
