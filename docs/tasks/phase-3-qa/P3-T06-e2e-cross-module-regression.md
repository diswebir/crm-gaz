---
id: P3-T06
phase: phase-3-qa
title: Full E2E Cross-Module Regression (Import→B2B Invoice→Finance→Loyalty→Export→Bot→Announcement→Audit→Backup)
status: DONE
depends_on: [P3-T01, P3-T02, P3-T03, P3-T04, P3-T05]
requirements: [FR-01, FR-06, FR-09, FR-12, FR-13, FR-14, FR-17, FR-19, ENH-05, ENH-06]
---

# P3-T06 — رگرسیون سرتاسری E2E بین ماژول‌ها

## 🎯 هدف (Goal)
اجرای یک سناریوی واقعی سرتاسری که همهٔ ماژول‌ها را به هم وصل می‌کند تا تعامل بین آن‌ها (نه فقط هر ماژول به‌تنهایی) در شرایط تولیدی سالم بماند.

## 🔧 مشخصات فنی (Technical Spec)
- **Test file:** `tests/Integration/Phase3E2eRegressionTest.php` (ترکیب HTTP dispatch و سرویس‌ها روی دیتابیس تست):
  1. ورود گروهی محصولات با Excel (قالب نمونه → Preview → Commit) و ساخت بچ انقضا برای یک محصول.
  2. ثبت مشتری سازمانی (B2B) توسط فروشنده + پروفایل سازمانی/رابط + برچسب فصلی + فالوآپ زمان‌بندی‌شده.
  3. صدور فاکتور قطعی سازمانی با مالیات دستی، ارسال و پرداخت جزئی؛ سپس پلن اقساط و ثبت چک صیادی با تصویر خصوصی.
  4. پرداخت یک قسط و کلیرشدن چک → به‌روزرسانی `paid_amount`/وضعیت پرداخت فاکتور؛ سطح وفاداری مشتری خودکار محاسبه شود.
  5. خروجی مشتریان (Excel و PDF) شامل ستون محصولات خریداری‌شده و خروجی فروش گزارش‌ها — بررسی Magic Bytes (‏`PK` برای XLSX و `%PDF`).
  6. اعلان مدیریت برای فروشنده → شمارندهٔ خوانده‌نشده → علامت خواندن → صفرشدن شمارنده.
  7. صف پس‌زمینه: رویداد `customer.created` (ثبت خودکار هنگام ساخت مشتری) با Transport جعلی موفق پردازش شود و `bot_logs` بدون توکن ثبت گردد.
  8. گزارش ممیزی: زنجیرهٔ اقدام‌های کلیدی سناریو در `audit_logs` موجود باشد.
  9. بکاپ PHP خالص گرفته و روی همان دیتابیس تست بازیابی شود؛ دادهٔ کلیدی سناریو پس از Restore سالم بماند.
- **Smoke مسیرها:** `GET` روی داشبورد، جستجوی سراسری، گزارش‌ها، لیست مشتریان/فاکتورها، فاینانس، فالوآپ‌ها، باشگاه مشتریان و سیستم (برای نقش مجاز) با `200`.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] سناریوی ۹ مرحله‌ای بدون خطا پاس شود و خروجی‌های XLSX/PDF معتبر باشند.
- [ ] پس از Restore بکاپ، داده‌های سناریو (مشتری/فاکتور/چک) دست‌نخورده بمانند.
- [ ] کل سوئیت تست (فاز ۱ تا ۳) همچنان صددرصد سبز باشد.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `tests/Integration/Phase3E2eRegressionTest.php (new, 1 test / 58 asserts)`
- **Test Results:**
  - P3-T06 subscriber: 1/1 passed (58 asserts) — import+batch, B2B org/tag/follow-up, taxed wholesale invoice, installments+cleared check settle to paid, loyalty bronze, CSV/XLSX/PDF exports, announcement read receipt, bot queue delivery, audit actions, HTTP smoke (15 routes), backup tamper/restore rollback.
