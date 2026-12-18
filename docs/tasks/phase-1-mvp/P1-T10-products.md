---
id: P1-T10
title: Products CRUD — Multi-Tier Pricing & Gaz-Specific Attributes (ENH-01 core)
phase: 1
priority: High
status: DONE
dependencies: [P1-T04, P1-T06]
persona: Backend Agent
req_ref: [FR-01, ENH-01]
---

## 🎯 Goal (هدف تسک)
مدیریت کامل محصولات گز با قیمت‌گذاری چندسطحی (تک حضوری/آنلاین/عمده)، مشخصات تخصصی محصول (نوع، مغز، درصد، بسته‌بندی، بچ و انقضا) و soft-delete — پایه‌ای که موجودی (T11) و فاکتور (T14) روی آن ساخته می‌شوند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- ماژول `Catalog`: مسیرها: `/products` (لیست + جستجوی نام/SKU + فیلتر فعال/نوع)، `/products/create`, `/products/{id}/edit`, `/products/{id}/delete` (soft).
- فیلدها: `name` (fa)، `sku` (تولید خودکار `GAZ-0001` اگر خالی — از `products_seq` در settings)، `barcode` اختیاری، `product_type` enum (loghmeh/ardi/angabini/sugar_free/gift — برچسب‌های فارسی)، `nut_type` (pistachio/almond/mixed/none)، `nut_percent` (0–100، فقط وقتی nut_type ≠ none)، `weight_g` (۲۵۰/۴۵۰/فله=۰ یا وزن آزاد)، `packaging` (متن آزاد: «جعبه ۴۵۰ گرمی»، «فله»)، `prices`: `base_price` (تک)، `price_online`, `price_wholesale` (BIGINT، تومان)، `low_stock_threshold` (پیش‌فرض ۱۰)، `batch_no` اختیاری، `expiry_date` میلادی (datepicker بومی + نمایش جلالی کنارش)، `is_active`.
- تصویر محصول: آپلود اختیاری (png/jpg/webp ≤ 2MB) در `storage/uploads/products/` + نمایش در لیست/انتخاب فاکتور.
- دسترسی: `products.view` برای همهٔ کارکنان لاگین؛ `products.manage` (create/edit/delete) فقط manager/admin (rep فقط خواندنی).
- اعتبارسنجی: قیمت‌ها ≥ ۰؛ درصد ۰..۱۰۰؛ `expiry_date` باید آینده یا امروز باشد (هشدار نرم، بلوکه نمی‌کند)؛ SKU تکراری → خطای حذف تکراری فارسی.
- RBAC: rep به `products.view` دسترسی دارد ولی دکمه‌های مدیریت را نمی‌بیند (UI) و واقعاً در بک‌اند بلوکه است (403).

## 🚫 Out of Scope (خارج از محدوده)
- کسر موجودی و دفتریت (P1-T11) · ایمپورت Excel (فاز ۲ — FR-01 بخش دوم) · گزارش سود (فاز ۲) · دسته‌بندی/برند (تک‌محصول‌محور؛ فاز ۲ در صورت نیاز).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** تولید SKU خودکار افزایشی بدون race (از جدول counter با قفل)؛ اعتبارسنجی درصد/قیمت؛ نرمال‌سازی ورودی عددی با ارقام فارسی.
- **Integration / API & Security Tests (CI):** CRUD کامل؛ rep → `403` روی `/products/create`؛ SKU تکراری → پیام فارسی؛ حذف → soft-delete و عدم نمایش در لیست ولی وجود در DB؛ بدون لاگین → redirect.
- **UI / E2E / Manual Checks:** فرم ایجاد با همهٔ فیلدهای گز؛ فیلتر لیست؛ واکنش‌گرایی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] CRUD کامل + قیمت ۳ سطحی + فیلدهای ENH-01 کار می‌کند؛ soft-delete رعایت شده.
- [ ] rep نمی‌تواند محصول بسازد/ویرایش کند (UI و بک‌اند).
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Catalog/ProductController.php · resources/views/products/* (list/form with Jalali dates, tiered prices, batch/expiry)
- **Test Results:** HTTP smoke creates invoice against seeded CI-DEMO-1 (retail tier); render products/index + form OK; php -l clean.
- **Notes / Risks:** Seed: CI-DEMO-1 (stock 100) for CI; real catalog via UI. Images: PNG/JPEG/WEBP only, random names, PHP-off in uploads/.
