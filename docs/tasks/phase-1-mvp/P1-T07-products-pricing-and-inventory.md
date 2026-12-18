---
id: P1-T07
title: Products, Pricing & Concurrency-Safe Inventory
phase: 1
priority: High
status: DONE
dependencies: [P1-T05]
persona: Backend Agent
req_ref: [FR-01, ENH-01]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی ماژول مدیریت محصولات گز (`FR-01` هسته) شامل CRUD با حذف نرم، قیمت‌گذاری سه‌سطحی (حضوری/اینترنتی/عمده-سازمانی)، فیلدهای پایه تخصصی گز (`ENH-01`)، هشدار کمبود موجودی، و سرویس موجودی امن در برابر همزمانی (`InventoryService`) با ثبت کامل لاگ گردش انبار.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Repositories (`app/Repositories/`):**
  - `ProductRepository.php`: Paginated search/filter (`q` by name/SKU, `status` active/inactive, `low_stock=1`, `gaz_type`), `findById()`, `findBySku()` (excluding soft-deleted), `create()`, `update()`, `softDelete()`, `countLowStock()`, `lowStockList(int $limit)`, `searchActiveForPicker(string $q)`.
  - `InventoryMovementRepository.php`: Insert movement row, list recent movements per product (paginated).
- **Services (`app/Services/`):**
  - `InventoryService.php`:
    - `deductItems(array $items, string $reason, string $refType, int $refId, ?int $actorId, ?string $note = null)`:
      - Expects `$items = [['product_id' => int, 'quantity' => int], ...]` (merges duplicate `product_id` entries if caller passes duplicates).
      - **Sorts by `product_id ASC`** to prevent deadlocks.
      - Runs inside active transaction or opens a write transaction.
      - Locks each row via `SELECT id, name, stock_qty, deleted_at FROM products WHERE id = ?` + `$db->forUpdateClause()`.
      - Checks existence/not soft-deleted and `$row['stock_qty'] >= $qty`; throws `ConflictException` with Persian message naming the product & available qty if insufficient.
      - Executes atomic guarded update `UPDATE products SET stock_qty = stock_qty - ?, updated_at = ? WHERE id = ? AND stock_qty >= ?` and asserts `rowCount === 1`.
      - Inserts `inventory_movements` row (`change_qty = -$qty`, `qty_before`, `qty_after`).
    - `restoreItems(array $items, string $reason, string $refType, int $refId, ?int $actorId, ?string $note = null)`: Same deterministic lock order, restores `stock_qty` (even if product was soft-deleted, so cancelled invoice restores ledger cleanly), logs `inventory_movements`.
    - `adjustStock(array $actor, int $productId, int $delta, string $reason, ?string $note = null)`: For manual restock (`restock`), damage (`damage`), or correction (`adjustment`); prevents negative final stock; logs `inventory_movements` + `audit_logs`.
  - `ProductService.php`: Full CRUD with validation (unique SKU among active products, non-negative integer prices & stock & threshold, `nut_percentage` 0–100 if given, `weight_grams > 0` if given, `gaz_type` e.g. لقمه‌ای، آردی، انگبینی، بدون قند، کادویی، سایر), initial `inventory_movements` entry on creation if `stock_qty > 0`, `audit_logs` on price change/delete, `priceForChannel(array $product, string $channel): int` helper.
- **Controller (`app/Controllers/ProductController.php`) & Routes:**
  - `GET /products` (`products.view`) — `sales_rep` can browse read-only (no create/edit/delete/adjust buttons).
  - `GET /products/create`, `POST /products` (`products.manage`)
  - `GET /products/{id}` (`products.view`) — product detail + recent inventory movement ledger (and quick stock adjust form for `products.manage`).
  - `GET /products/{id}/edit`, `POST /products/{id}` (`products.manage`)
  - `POST /products/{id}/adjust-stock` (`products.manage`)
  - `POST /products/{id}/delete` (`products.manage`) — soft delete.
  - `GET /api/v1/products/search` (`products.view`) — lightweight JSON autocomplete for invoice picker (`session_write_close()`).
- **Views (`app/Views/products/`):** `index.php` (low-stock warning badge in amber/red, 3 prices formatted cleanly), `form.php` (basic + 3-tier pricing + Gaz attributes section), `show.php` (details + stock adjustment + movement history table).

## 🚫 Out of Scope (خارج از محدوده)
- No bulk Excel import (Phase 2 `FR-01`).
- No batch/lot numbers & expiration date alerts (Phase 2 `ENH-01`).
- No multi-warehouse stock (deferred `ENH-02`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `ProductServiceTest`: `priceForChannel()` maps `in_person -> price_retail`, `online -> price_online`, `b2b -> price_wholesale` (falls back gracefully to `price_retail` if 0? Wait: keep explicit `price > 0 ? price : price_retail` documented & tested).
  - Validation rejects duplicate active SKU, negative prices, negative initial stock, `nut_percentage > 100`.
- **Integration / API & Security Tests:**
  - `InventoryServiceTest`:
    - `deductItems` succeeds across multiple items, records accurate `qty_before`/`qty_after` in `inventory_movements`.
    - `deductItems` with duplicate `product_id` lines sums quantities before checking stock.
    - `deductItems` fails when second item lacks stock and **rolls back** the first item's deduction (atomicity).
    - `deductItems` NEVER allows `stock_qty` to drop below 0 (including sequential/simulated concurrent race test using two independent connections against a file-backed DB: with stock=5, two concurrent requests each deducting 4 -> exactly one succeeds leaving stock=1, the other fails with `ConflictException`!).
    - `restoreItems` returns exact stock and records movement.
    - `adjustStock` rejects damage exceeding current stock.
  - `ProductRbacTest`:
    - `sales_rep` can `GET /products` and `/api/v1/products/search`, CANNOT `POST /products`, `POST /products/{id}`, `POST /products/{id}/adjust-stock`, or `POST /products/{id}/delete` (`403`).
    - Soft-deleted product does not appear in active list or picker, and its SKU can be reused.
- **UI / E2E / Manual Checks:**
  - Create a Gaz product (e.g. گز لقمه‌ای ۲۸٪ پسته ۴۵۰ گرمی), verify low-stock badge triggers when `stock_qty <= low_stock_threshold`, adjust stock, verify ledger displays Jalali timestamps and Persian digits.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] CRUD محصولات با حذف نرم، SKU یکتا (در رکوردهای فعال)، قیمت‌گذاری سه‌سطحی و فیلدهای پایه گز کار کند.
- [x] `InventoryService` با قفل سطح ردیف (`FOR UPDATE`)، مرتب‌سازی `product_id ASC` و آپدیت شرطی `WHERE stock_qty >= ?` مانع از منفی‌شدن موجودی و Deadlock شود.
- [x] تمام تغییرات موجودی (اولیه، شارژ، ضایعات، اصلاح دستی، کسر/برگشت) در `inventory_movements` ثبت شوند.
- [x] کارشناس فروش فقط دسترسی مشاهده/جستجو داشته باشد و نتواند محصول یا قیمت/موجودی را تغییر دهد (`403`).
- [x] تمام تست‌های جدید (شامل تست همزمانی/اتمیک) و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/{ProductRepository,InventoryMovementRepository}.php`, `app/Services/{InventoryService,ProductService}.php`, `app/Controllers/ProductController.php`, `app/Views/products/{index,form,show}.php`, `app/bootstrap.php`, `app/routes.php`, `app/Services/StaffService.php` (`regex` -> `alpha_dash`), `tests/Integration/ProductAndInventoryTest.php`.
- **Test Results:** `php -l` passed on all modified/created files; `php tests/run.php` -> `56 passed, 0 failed, 56 total | Assertions: 573`.
- **Notes / Risks:** `InventoryService` merges duplicate `product_id` lines, locks in `product_id ASC` order, and uses guarded `WHERE stock_qty >= ?` updates. Editing a product deliberately does not directly overwrite `stock_qty`; adjustments go through `adjustStock()` to preserve a complete ledger.
