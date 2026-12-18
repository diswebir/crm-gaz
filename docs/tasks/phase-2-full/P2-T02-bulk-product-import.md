---
id: P2-T02
phase: phase-2-full
title: Bulk Product Import via Excel/CSV & Template
status: DONE
depends_on: [P2-T01]
requirements: [FR-01]
---

# P2-T02 — ورود گروهی محصولات با Excel/CSV

## 🎯 هدف (Goal)
امکان دانلود فایل نمونه (`.xlsx` و `.csv`) و بارگذاری گروهی محصولات با پیش‌نمایش اعتبارسنجی سطربه‌سطر، انتخاب حالت ایجاد/به‌روزرسانی بر اساس SKU، و ثبت دقیق گزارش ممیزی و موجودی.

## 🔧 مشخصات فنی (Technical Spec)
- **Service:** `app/Services/ProductImportService.php` — parses `.xlsx` (`SimpleXLSX`) and `.csv` (UTF-8 / BOM), validates each row against `ProductService` rules, normalizes Persian digits (`Digits::toLatin`), returns preview summary (`valid`, `errors`, `rows`), and commits inside `Database::writeTransaction()`. Also builds `.xlsx` (`SimpleXLSXGen`) and `.csv` templates.
- **Controller & Routes (`ProductController`):**
  - `GET /products/import` (`products.manage`)
  - `GET /products/import/template?format=xlsx|csv` (`products.manage`)
  - `POST /products/import/preview` (`products.manage`) — validates uploaded file (strict extension/size, max 5MB, max 2000 rows), stores parsed preview token in `storage/cache/imports/` (with `realpath` guard).
  - `POST /products/import/commit` (`products.manage`) — executes create/upsert from validated staged JSON, logs `product.bulk_imported`.
- **Views:** `app/Views/products/import.php` + button in `app/Views/products/index.php`.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] دانلود فایل نمونه `.xlsx` و `.csv` سالم و فارسی انجام شود.
- [ ] پیش‌نمایش خطای دقیق هر سطر (مثل SKU تکراری/نامعتبر، قیمت منفی، نوع گز نامعتبر) را پیش از ثبت نمایش دهد.
- [ ] حالت «فقط افزودن جدید» و «افزودن یا به‌روزرسانی بر اساس SKU» درست کار کند و فایل نامعتبر/خراب ایمن رد شود.
- [ ] فروشنده فاقد مجوز `products.manage` پاسخ `403` دریافت کند.
- [ ] تست‌های یکپارچگی و امنیتی پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
