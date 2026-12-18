---
id: P2-T09
phase: phase-2-full
title: Analytics Dashboard & Local Chart.js Reports (No AI)
status: DONE
depends_on: [P2-T01]
requirements: [FR-09]
---

# P2-T09 — داشبورد تحلیلی و نمودارهای گرافیکی (`Chart.js` محلی)

## 🎯 هدف (Goal)
پیاده‌سازی صفحه گزارش‌ها و نمودارهای تحلیلی (فقط گرافیکی و جدولی — **بدون بخش تحلیل متنی AI**) با `Chart.js` محلی: روند فروش در بازه شمسی، مقایسه کانال‌ها، B2B در برابر B2C، پرفروش‌ترین گزها و جدول رتبه فروشندگان با انتساب تاریخی.

## 🔧 مشخصات فنی (Technical Spec)
- **Repository:** `app/Repositories/AnalyticsRepository.php` — computes revenue trend (bucketed by Jalali day/month), channel comparison, B2B vs B2C (`customer_type_snapshot`), top products (qty & revenue), and salesperson leaderboard (`salesperson_id`, `salesperson_name_snapshot`) strictly from non-deleted finalized invoices in `[fromUtc, toUtc)`.
- **Controller & Routes:** `AnalyticsController` — `GET /analytics` and `GET /api/v1/analytics` (both gated by `dashboard.view_all`; API releases session lock).
- **Views:** `app/Views/analytics/index.php` loading `assets/js/chart.min.js`, reading live CSS theme variables (`--c-primary`, `--c-ink`, `--c-line`) and supporting all 10 light/dark palette combinations.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] نمودارهای روند فروش، کانال‌ها، B2B/B2C، پرفروش‌ترین محصولات و جدول رتبه فروشندگان با داده‌های واقعی و بازه تاریخ شمسی رندر شوند.
- [ ] `Chart.js` کاملاً محلی (`assets/js/chart.min.js`) بارگذاری شود و هیچ فیلد یا بخش AI وجود نداشته باشد.
- [ ] کارشناس فروش (`sales_rep`) به `/analytics` دسترسی نداشته باشد (`403`).
- [ ] تست‌های کوئری و RBAC پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
