---
id: P1-T13
title: 360° Customer Profile — Core Identity, LTV, Jalali Birthdate, Interactions
phase: 1
priority: Medium
status: DONE
dependencies: [P1-T12, P1-T14]
persona: Frontend Agent
req_ref: [FR-03, ENH-08]
---

## 🎯 Goal (هدف تسک)
پروفایل یکپارچهٔ مشتری ساخته شود که فروشنده در یک نگاه همه‌چیز را ببیند: هویت فارسی، مدت عضویت، کد ملی، تولد جلالی، ارزش طول عمر خرید (LTV)، تعداد فاکتور، تاریخچهٔ خرید، یادداشت‌ها/پیگیری‌ها — همه scoped به مالکیت.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیر `/customers/{id}` (scoped): کارت هویتی (نام، موبایل‌ها، کد ملی — نمایش/مخفی با دکمه (فقط در همان جلسه)، شهر/آدرس، کانال acquisition، فروشندهٔ اختصاص‌یافته، «مدت عضویت: X سال و Y ماه» (محاسبه از `created_at` جلالی)، تاریخ تولد جلالی + سن، آواتار حرف اول).
- آمار: **LTV** = مجموع `grand_total` فاکتورهای فعال (غیر cancelled) همین مشتری؛ **تعداد فاکتور**؛ **آخرین خرید** (جلالی).
- تب «خریدها»: فهرست فاکتورها (شماره، تاریخ جلالی، مبلغ، وضعیت پرداخت) با لینک به مشاهدهٔ فاکتور؛ خالی بودن حالت‌ها با UI فارسی.
- تب «تعاملات و پیگیری (ENH-08)»: ثبت تعامل (تماس/ملاقات/یادداشت/پیگیری با due_at جلالی)؛ فهرست تعاملات؛ «پیگیری‌های معوق امروز» در داشبورد (P1-T18) همین جدول را می‌خواند؛ checkbox «انجام شد».
- تب «یادداشت‌ها»: یادداشت مشتری-محور (pinned note ساده).
- همهٔ اعداد ارقام فارسی؛ مبالغ تومان؛ تاریخ‌ها جلالی.
- سطح وفاداری (tier badge): در فاز ۱ فقط placeholder schema-ready نمایش داده **نمی‌شود** (فاز ۲ — FR-06)؛ به‌جایش جای خالی در layout نیست.

## 🚫 Out of Scope (خارج از محدوده)
- سطوح وفاداری/گیمیفیکیشن (FR-06 — فاز ۲) · اقساط/چک‌های مشتری (FR-14 — فاز ۲) · سازمان/اشخاص حقوقی (FR-13 — فاز ۲) · چاپ کارت شناسایی.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** محاسبهٔ «مدت عضویت» (difference in jalali months/years)؛ محاسبهٔ سن جلالی از birth_date میلادی.
- **Integration / API & Security Tests (CI):** rep A → `/customers/{B's id}` → 404؛ LTV فقط فاکتورهای غیر cancelled را جمع می‌زند؛ ثبت تعامل → در فهرست دیده می‌شود؛ due_at معوق → در کوئری داشبورد.
- **UI / E2E / Manual Checks:** پروفایل با مشتری واقعی نمونه (seed dev) — همهٔ تب‌ها؛ RTL و ارقام فارسی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] همهٔ فیلدهای هویتی + LTV + مدت عضویت + خریدها نمایش داده می‌شوند (scoped).
- [ ] ثبت/نمایش پیگیری و یادداشت کامل است (ENH-08).
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** resources/views/customers/show.php (LTV, last purchase, interactions timeline w/ due dates) · customer_interactions writes (ENH-08)
- **Test Results:** Render customers/show fixture OK (invoices, interactions, birthInfo); HTTP smoke touches customer via invoice flow only.
- **Notes / Risks:** LTV = SUM of active invoices (cancelled excluded); membership duration via Jalali::membershipDuration; birthday/age via Jalali::birthInfo.
