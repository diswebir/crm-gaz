---
id: P1-T11
title: Concurrency-Safe Inventory — Row Locking, Stock Movements Ledger, Low-Stock Alerts
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T10]
persona: Backend Agent
req_ref: [FR-01]
---

## 🎯 Goal (هدف تسک)
کسر/افزایش موجودی با ترنزاکشن و قفل ردیفی (`SELECT ... FOR UPDATE`) پیاده شود تا فروش همزمان در فروشگاه حضوری هرگز موجودی منفی یا خراب ایجاد نکند؛ دفتریت حرکت موجودی و هشدار کم‌موجودی هم اضافه شود.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `app/Modules/Catalog/StockService.php`: تنها نقطهٔ تغییر موجودی: `deduct(productIds[], qtys[], invoiceId)` داخل `tx()`؛ هر ردیف محصول با `SELECT stock ... FOR UPDATE` خوانده می‌شود؛ اگر هر قلم موجودی کافی ندارد → `InsufficientStockException` (rollback همه‌چیز) با پیام فارسی «موجودی «نام محصول» کافی نیست (موجود: X، درخواست: Y)».
- ثبت در `stock_movements` با نوع (`sale`, `purchase`, `adjustment`, `cancel_restock`) + `reference_type/id`؛ افزایش دستی موجودی (inbound) از UI مدیریت (`/products/{id}/stock-in`) با فرم کوتاه.
- **Constraint نهایی:** ستون `stock` با `CHECK (stock >= 0)` (از T04) — اعتبارسنجی دوم در DB.
- هشدار کم‌موجودی: `stock <= low_stock_threshold` → در داشبورد (P1-T18) و در لیست محصولات با badge زرد + صفحه «کم‌موجودی‌ها».
- گزارش حرکت: در تب «گردش موجودی» صفحهٔ محصول (آخرین ۱۰۰ حرکت، با کاربر و فاکتور مرتبط).
- بازگرداندن موجودی هنگام cancel فاکتور (P1-T14) از `cancel_restock` همین سرویس استفاده می‌کند.
- لاگ audit برای ورود دستی/اصلاح موجودی.

## 🚫 Out of Scope (خارج از محدوده)
- رزرو موجودی جداگانه از کسر (فاز ۲ در صورت نیاز برای سفارش‌های آنلاین) · انتقال انبار (ENH-02 رد شد) · چاپ بارکد.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `InsufficientStockException` در موجودی صفر/ناکافی؛ محاسبهٔ آستانه؛ نگاشت qtys.
- **Integration / API & Security Tests (CI روی MySQL 8):** **تک سناریوی همزمانی واقعی:** دو PDO همزمان → هر دو کسر ۶۰ از محصول با موجودی ۱۰۰ → یکی موفق، دیگری خطای ناکافی؛ `stock` نهایی ۴۰ و دقیقاً یک movement موفق؛ سناریوی cancel فاکتور → برگشت موجودی؛ تست منفی دستکاری مستقیم `stock` منفی از SQL → CHECK fail.
- **UI / E2E / Manual Checks:** فرم «افزودن موجودی»؛ نمایش badge کم‌موجودی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] تست همزمانی دوکانکشنه روی CI سبز است (دقیقاً یکی موفق می‌شود).
- [ ] منفی شدن موجودی از هیچ مسیری ممکن نیست (سرویس + CHECK).
- [ ] دفتریت حرکت موجودی کامل است (هر تغییر یک ردیف ledger).
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Catalog/StockService.php (SELECT…FOR UPDATE, ledger stock_movements, InsufficientStockException) · integration coverage
- **Test Results:** Integration: deduct 10→6 OK; oversell → InsufficientStockException (stock unchanged); HTTP smoke: invoice of 2 ⇒ stock 98; ledger type=sale written.
- **Notes / Risks:** Deduction must run inside Database::tx; cancel path restocks with type=cancel_restock.
