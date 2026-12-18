---
id: P1-T07
title: محصولات، قیمت چندسطحی، ویژگی‌های گز و موجودی امن
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T02, P1-T05]
persona: Backend/Frontend
req_ref: [FR-01, ENH-01, ENH-02]
---

## 🎯 Goal (هدف تسک)
مدیریت کامل محصولات گز (CRUD با حذف نرم، سه قیمت خرده/آنلاین/عمده، ویژگی‌های اختصاصی گز) و **موجودی امن همزمان** با ردیابی محل کالا (کارخانه/فروشگاه/آنلاین) و گزارش جابه‌جایی‌ها بسازیم.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **محصولات (FR-01):**
  - `Controllers/Admin/ProductsController` زیر `/admin/products` (permission: `products.manage` برای نوشتن، `products.view` برای خواندن — reps فقط مشاهده):
    - لیست: جستجوی ساده (نام/SKU)، فیلتر فعال/غیرفعال/کم‌موجودی، صفحه‌بندی ۲۵تایی.
    - ایجاد/ویرایش: `sku` (یکتا، اجباری، الگوی انگلیسی/عددی)، `name`، `category`، ویژگی‌های ENH-01: `gaz_type` (لقمه‌ای، آردی، انگبینی، بدون‌قند، کادویی)، `nut_type` (پسته/بادام/گردو/بدون‌مغز)، `nut_percent` (18/28/40/...), `weight_grams` (250/450/...), `batch_no`, `expiry_date` (جلالی ورودی → ذخیره میلادی)، `low_stock_threshold`، سه قیمت `price_retail/online/wholesale` (ریال، ورودی با جداکننده تومان از `money_in()`).
    - حذف نرم (`deleted_at`) — **ممنوعیت حذف اگر ردیف فاکتوری به نام اسنپ‌شات دارد فاین نیست (اسنپ‌شات نام مستقل است)**؛ حذف فقط اگر `product_stock.qty=0` نباشد؟ — **قانون:** حذف نرم مجاز است (موجودی صفر نشود؛ اگر موجودی > 0 باشد، پیام هشدار و اجبار به صفر کردن از طریق «adjust» اول). 
  - `Services/ProductService.php`: اعتبارسنجی منطقی (قیمت‌ها ≥ 0، `nut_percent` در بازه مجاز، `expiry_date` منطقی).
- **موجودی (ENH-02 پایه):**
  - صفحه `/admin/inventory`: جدول محصول × محل‌ها (ستون‌های FACTORY/STORE/ONLINE)، ویرایش سریع تعداد، دکمه «انتقال» (from/to/qty/توضیح) و «تعدیل» (adjust با دلیل) → ثبت در `stock_moves` با `user_id`.
  - **سرویس `StockService`:**
    - `deduct(productId, locationId, qty, refType, refId, userId, $db=null)` — الگوی اتمیک بخش ۴ معماری (`UPDATE ... WHERE qty >= ?` + بررسی affected rows) داخل تراکنش؛ شکست → exception فارسی «موجودی کافی نیست».
    - `transfer`, `adjust`, `restock` — همه با ثبت `stock_moves`.
  - **هشدار کم‌موجودی:** در لیست محصولات و داشبورد (T12): `qty <= low_stock_threshold` با برچسب زرد/قرمز. (اعلان ایمیلی/تلگرام نداریم — ADR-005.)
- **قیمت:** تغییر هر قیمت → audit با قبل/بعد (`product.price_change` — فراخوانی از `AuditService`).
- RBAC: scope فقط view برای rep؛ نوشتن محصول/موجودی = manager/super_admin.

## 🚫 Out of Scope (خارج از محدوده)
- ورود گروهی اکسل (Phase 2 — FR-01 ادامه).
- هشدار انقضای نزدیک (فیلتر تاریخ انقضا در لیست هست، اعلان خودکار Phase 2/ENH-04).
- بهای تمام‌شده/انبارداری چندمرحله‌ای، سریال/IMEI، چندواحد (گرم/کیلو) — فقط وزن به‌عنوان ویژگی.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** `tests/unit/StockServiceTest.php` — deduct موفق؛ کسر بیش از موجودی → exception و صفر تغییر؛ adjust/transfer با ثبت `stock_moves` صحیح.
- **Unit (همزمانی — هسته):** `tests/unit/StockConcurrencyTest.php` — **دو اتصال DB مستقل** به یک فایل SQLite: تراکنش A مقدار را کم می‌کند ولی commit نمی‌کند؛ تراکنش B در همین لحظه همان ردیف را کم می‌کند → یکی موفق و دیگری blocked/شکست‌خورده؛ پس از commit نهایی `qty >= 0` همیشه. (الگوی واقعی race، نه mock.)
- **Feature:** `tests/feature/ProductsCrudTest.php` — ایجاد/ویرایش/لیست/حذف نرم؛ SKU تکراری → 422؛ rep با POST → 404/403؛ قیمت نامعتبر → 422 با پیام فارسی.
- **Feature:** `tests/feature/InventoryUiTest.php` — انتقال بین دو محل + ردیف `stock_moves`؛ تعدیل منفی رد می‌شود.
- **Unit:** `tests/unit/ProductValidationTest.php` — بازه‌ها، تاریخ جلالی ورودی محصول (نمونه‌های شناخته‌شده)، قیمت‌های منفی.
- **دستی:** فهرست کم‌موجودی + رنگ هشدار.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] CRUD کامل + حذف نرم + RBAC (تست).
- [ ] کسر همزمان با دو اتصال واقعی: هیچ‌وقت موجودی منفی نمی‌شود (تست سبز).
- [ ] هر تغییر قیمت در audit ثبت شده.
- [ ] ویژگی‌های ENH-01 در فرم و لیست موجود و اعتبارسنجی‌شده.
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
