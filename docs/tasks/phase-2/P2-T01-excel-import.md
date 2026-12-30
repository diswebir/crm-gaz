---
id: P2-T01
title: Bulk Excel/CSV Product Import (template + validation preview + row-level error report)
phase: 2
priority: High
status: TODO
dependencies: [P1-T10]
persona: Backend Agent
req_ref: [FR-01]
---

## 🎯 Goal (هدف تسک)
ادمین/مدیر بتواند فهرست محصولات را به‌صورت گروهی با فایل **CSV واقعی یا XLSX** وارد کند؛ سیستم قالب نمونه قابل دانلود بدهد، قبل از اعمال پیش‌نمایش و اعتبارسنجی ردیفی بدهد و پس از اعمال، گزارش خطا/موفقیت سطر‌به‌سطر نمایش دهد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مسیرها: `/products/import` (GET فرم + دانلود قالب `/products/import/template?format=csv|xlsx`) و `/products/import/preview` (POST) و `/products/import/commit` (POST).
- قالب ستون‌ها: `sku,name,product_type,nut_type,nut_percent,weight_g,packaging,base_price,price_online,price_wholesale,stock,low_stock_threshold,batch_no,expiry_date` (Jalali `YYYY/MM/DD` برای انقضا، ارقام فارسی/انگلیسی هر دو پذیرفته).
- فایل‌های CSV (۸۰ افزایش BOM-tolerant) و XLSX (ZipArchive؛ ستون‌ها از `xl/sharedStrings.xml` + `xl/worksheets/sheet1.xml`؛ در نبود ext-zip → فقط CSV).
- اعتبارسنجی ردیفی: sku تکراری (در فایل یا دیتابیس→Update در صورت انتخاب)، enumها، عددها، تاریخ شمسی، نام اجباری؛ خطاها فارسی، شماره سطر دقیق.
- پیش‌نمایش: جدول ۱۰۰ سطر اول با وضعیت هر سطر (جدید/به‌روزرسانی/خطا) + آمار کلی؛ هیچ تغییری در DB اعمال نمی‌شود.
- commit: فقط در تراکنش؛ برای هر سطر معتبر INSERT/UPDATE؛ موجودی اولیه در دفتر `stock_movements` با type=adjustment ثبت می‌شود؛ audit `products.import`.
- گزارش نهایی: جدول موفقیت/خطا؛ دانلود CSV خطاها.
- RBAC: `products.manage`.

## 🚫 Out of Scope (خارج از محدوده)
- ایمپورت مشتری/فاکتور (زمان بعدی اگر کاربر بخواهد) · فرمت‌های غیر CSV/XLSX · زمان‌بندی ایمپورت.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** parser ردیف CSV/XLSX با BOM و کوتیشن؛ تبدیل ارقام فارسی؛ parse تاریخ جلالی؛ اعتبارسنجی enum.
- **CI (integration):** اجرای commit با فایل نمونه روی MySQL موقت → شمارش محصولات/حرکت‌ها؛ تست ردیفی خطاها.
- **UI:** فرم + پیش‌نمایش + commit (رندر فیxture).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] قالب CSV و XLSX هر دو دانلود می‌شوند؛ XLSX با داده نمونهٔ معتبر بدون خطا ایمپورت می‌شود.
- [ ] فایل خراب (sku تکراری/enum نامعتبر/تاریخ غلط) → پیش‌نمایش خطا با سطر دقیق؛ صفر تغییر قبل از commit.
- [ ] بعد از commit، محصولات و stock_movements ثبت و audit زده می‌شود؛ CI سبز.
