---
id: P1-T18
title: Minimal Dashboards — Admin & Salesperson KPIs, Quick-Action Widgets, SVG Charts
phase: 1
priority: High
status: DONE
dependencies: [P1-T11, P1-T14]
persona: Frontend Agent
req_ref: [FR-11, FR-09]
---

## 🎯 Goal (هدف تسک)
داشبوردهای نقشی ساخته شوند: مدیریت با KPI کل فروش/کانال/کم‌موجودی/فاکتورهای پرداخت‌نشده و فروشنده با آمار شخصی + پیگیری‌های معوق + ویجت‌های میانبر پرتکرار (مشتری جدید، فاکتور جدید…) — بدون کتابخانه‌ی خارجی نموداری (SVG سرورساید).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `/dashboard` (پس از لاگین ریدایرکت می‌شود) — دو نما بر اساس نقش:
  - **مدیر/ادمین:** کارت‌های KPI: فروش امروز (جلالی)، فروش «این ماه جلالی» + مقایسهٔ درصدی با ماه قبل، تعداد فاکتور ماه، ماندهٔ دریافتنی (unpaid+partial)، تعداد کم‌موجودی (لینک به لیست)، تعداد مشتری جدید ماه. **نمودار SVG میله‌ای** فروش ۱۴ روز اخیر + تفکیک فروش به تفکیک **کانال** (حضوری/اینترنتی/سازمانی — horizontal bar). جدول «آخرین ۵ فاکتور» scoped. ویجت‌های میانبر: «فاکتور جدید»، «مشتری جدید»، «محصول جدید»، «بکاپ دانلود» (admin).
  - **فروشنده:** KPI شخصی: فروش امروز/این ماه من، تعداد مشتریان من، مشتریان بدون خرید > ۹۰ روز، پیگیری‌های معوق (due_at ≤ امروز و done=0 — لینک به پروفایل‌ها). نمودار SVG میله‌ای فروش ۱۴ روز من. ویجت‌ها: «فاکتور جدید»، «مشتری جدید»، «پیگیری امروز».
- نمودارها: `app/Support/SvgChart.php` — bar chart + horizontal bar با برچسب و مقدار فارسی؛ رنگ‌ها از CSS Variables تم (همان ۵ پالت) — یعنی خودکار RTL/OK در هر ۱۰ ترکیب.
- کش: نتایج KPI سنگین تا ۶۰ ثانیه cache فایلی (`storage/cache/kpi-{role}-{uid}-{hour}.json`)؛ دکمهٔ «بروزرسانی» برای bypass.
- همهٔ اعداد ارقام فارسی؛ مبالغ تومان؛ تاریخ‌ها جلالی.

## 🚫 Out of Scope (خارج از محدوده)
- گزارش‌های خروجی Excel/PDF (FR-12 — فاز ۲) · نمودارهای پیشرفته (line/donut — فاز ۲) · AI insights (فاز ۳) · real-time push.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** تولید path/rect صحیح SVG (تعداد bars = داده‌ها)؛ فرمت‌کنندهٔ KPI پول (میلیارد/میلیون اختصار فارسی: «۱٫۲ میلیارد تومان»).
- **Integration / API & Security Tests (CI):** rep صفحه را باز می‌کند → اعداد فقط خودش؛ admin → کل؛ بدون داده → حالت خالی فارسی (نه خطا)؛ cache فایل ساخته می‌شود.
- **UI / E2E / Manual Checks:** لاگین با دو نقش و مقایسهٔ داشبورد؛ RTL نمودارها؛ ریسپانسیو موبایل.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] هر دو داشبورد کامل، scoped و بدون کتابخانهٔ خارجی کار می‌کنند.
- [ ] نمودارهای SVG در هر ۱۰ ترکیب تم رنگ درست می‌گیرند.
- [ ] ویجت‌های میانبر به مسیر درست می‌روند.
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Dashboard/DashboardController.php · resources/views/dashboard/index.php · app/Support/SvgChart.php · **FR-09 base added:** /reports (KPIs, daily trend, channel split, top products, leaderboard) + CSV export + nav entry
- **Test Results:** Render dashboard + reports OK (31/31); HTTP smoke: GET /dashboard contains داشبورد; CSV export smoke via render fixtures; php -l clean.
- **Notes / Risks:** KPI scope for sales_rep = own data only; FR-09 full analytics/AI in phase 2 per ROADMAP; charts are dependency-free SVG.
