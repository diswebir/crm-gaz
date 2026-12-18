---
id: P2-T04
phase: phase-2-full
title: Global Command Palette (Ctrl+K) & Advanced Customer Filter
status: DONE
depends_on: [P2-T01]
requirements: [FR-04, FR-10, ENH-03]
---

# P2-T04 — جستجوی سراسری (`Ctrl+K`) و فیلتر پیشرفته مشتریان

## 🎯 هدف (Goal)
ارتقای جستجو به پالت فرمان سراسری (`Ctrl+K` / `Cmd+K`) روی مشتریان، فاکتورها، محصولات، چک‌ها و پرسنل (با رعایت کامل RBAC) و افزودن فیلتر چندمعیاره پیشرفته در لیست مشتریان همراه با هشدار زنده تکراری در فرم ثبت مشتری.

## 🔧 مشخصات فنی (Technical Spec)
- **Search (`SearchService` & `SearchController`):** Expand `GET /api/v1/search` to also return RBAC-scoped `checks` (by Sayadi ID / check number) and `staff` (only when `staff.view` is granted). Keep `$session->release()`.
- **Command Palette UI:** Alpine.js modal in `app/Views/partials/topbar.php` triggered by `Ctrl+K` / `Cmd+K` or topbar button, debounced fetch (220ms), keyboard `ArrowUp`/`ArrowDown`/`Enter`/`Escape`, zero CDN.
- **Advanced Customer Filter (`CustomerRepository::paginate`, `CustomerController::index`, `app/Views/customers/index.php`):** Add `city`, `tag_id`, `loyalty_tier_id`, `from`, `to` (Jalali registration dates), `inactive_days` (no finalized invoice in last N days), and collapsible filter drawer.
- **Live Duplicate Check (`ENH-03`):** Enhance `app/Views/customers/form.php` to display non-intrusive live badge on `phone` / `national_id` blur (privacy-safe: only shows link if caller owns/can view the match).

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] فشردن `Ctrl+K` / `Cmd+K` مودال جستجوی سراسری را باز کرده و با صفحه‌کلید قابل انتخاب باشد.
- [ ] جستجوی سراسری روی چک‌ها/مشتریان/فاکتورها/پرسنل دقیقاً RBAC و ایزولاسیون ردیفی را رعایت کند.
- [ ] فیلتر چندمعیاره مشتریان (شهر، برچسب، سطح وفاداری، بازه تاریخ شمسی، غیرفعال‌ها) به‌همراه صفحه‌بندی درست کار کند.
- [ ] تست‌های امنیتی و فیلتر پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
