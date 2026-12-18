---
id: P2-T08
phase: phase-2-full
title: Customer Export to Excel (.xlsx) & RTL PDF with Purchased Products
status: DONE
depends_on: [P2-T01, P2-T04]
requirements: [FR-12]
---

# P2-T08 — خروجی مشتریان به Excel و PDF فارسی RTL همراه با محصولات خریداری‌شده

## 🎯 هدف (Goal)
ارائه خروجی مشتریان فیلترشده یا انتخاب‌شده در قالب‌های **Excel (`.xlsx`)**، **CSV UTF-8 BOM** و **PDF فارسی RTL** (`mPDF`) همراه با **لیست ساختاریافته محصولات خریداری‌شده توسط هر مشتری** و رعایت کامل RBAC.

## 🔧 مشخصات فنی (Technical Spec)
- **Service:** `app/Services/CustomerExportService.php` — fetches matching customers (respecting `?int $assignedScope` and optional `ids[]` selection), loads aggregated purchased products from non-deleted finalized `invoices` + `invoice_items` in **one** batched query (zero N+1!), generates:
  - `.xlsx` via `Shuchkin\SimpleXLSXGen` (Sheet 1: مشتریان + ستون خلاصه محصولات، Sheet 2: ریز ساختاریافته محصولات خریداری‌شده به تفکیک مشتری؛ فرمول‌زدایی CSV/Excel injection با پیشوند `'` برای مقادیر شروع‌شده با `=`, `+`, `-`, `@`).
  - `.csv` (UTF-8 BOM + formula-injection safe).
  - `.pdf` via `mPDF` + `Vazirmatn` using `app/Views/customers/export_pdf.php`.
- **Route:** `GET /customers/export` (`customers.export`, `?format=xlsx|csv|pdf` + filter query params / `ids`), calls `$session->release()` before generating bytes, logs `customer.exported`.
- **UI:** Export dropdown buttons in `app/Views/customers/index.php` preserving current active filters + optional row checkboxes.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] خروجی `.xlsx`، `.csv` و `.pdf` با رعایت فیلترهای فعال و انتخاب سطرها دانلود شوند.
- [ ] لیست ساختاریافته محصولات خریداری‌شده توسط هر مشتری در خروجی اکسل (شیت جداگانه + خلاصه) و PDF موجود باشد.
- [ ] کارشناس فاقد مجوز `customers.export` خطای `403` بگیرد؛ مقادیر حساس در اکسل/CSV در برابر Formula Injection ایمن شوند.
- [ ] آزادسازی قفل نشست پیش از تولید فایل و ثبت در `audit_logs` انجام شود.
- [ ] تست‌های یکپارچگی و امنیتی پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
