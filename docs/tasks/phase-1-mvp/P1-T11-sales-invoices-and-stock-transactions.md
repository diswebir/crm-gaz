---
id: P1-T11
title: Sales Invoices & Atomic Stock Transactions
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T07, P1-T08, P1-T09]
persona: Backend Agent
req_ref: [FR-07, FR-16, ENH-05]
---

## 🎯 Goal (هدف تسک)
پیاده‌سازی کامل موتور فاکتور و پیش‌فاکتور فروش (`FR-07`) شامل شماره‌گذاری ترتیبی قفل‌شده، کسر اتمیک موجودی هنگام قطعی‌سازی، تبدیل پیش‌فاکتور به فاکتور قطعی، ابطال با برگشت خودکار موجودی، مالیات دستی اختصاصی فروش‌های سازمانی (B2B)، روش ارسال و کد رهگیری (`FR-16`) و حفظ اسنپ‌شات‌های تاریخی با رعایت سخت‌گیرانه RBAC.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Repositories (`app/Repositories/`):**
  - `InvoiceSequenceRepository.php`: `nextNumber(string $docType, int $jalaliYear, string $prefix): string` — inside active transaction, locks row `(doc_type, jalali_year)` with `FOR UPDATE` (inserting with `0` if absent via `INSERT IGNORE` + `SELECT ... FOR UPDATE`), increments `last_number`, formats e.g. `INV-1405-00001` or `PRF-1405-00001`.
  - `InvoiceRepository.php`: Mandatory RBAC scope `?int $salespersonScope` on `paginate()` and `findById()` (`AND i.salesperson_id = :scope` — note: also supports customer-profile access check when loading through owned customer in `CustomerProfileService`), `findItems(int $invoiceId)`, `create()`, `update()`, `replaceItems()`, `softDelete()`.
- **Service (`app/Services/InvoiceService.php`):**
  - **Financial Calculation (pure helper `calculateTotals()`):**
    - For each line item: `quantity >= 1`, `unit_price >= 0`, `line_discount >= 0` (`<= quantity * unit_price`), `line_total = (quantity * unit_price) - line_discount`.
    - `subtotal = sum(line_total)`.
    - `discount_amount` (invoice-level, `0 <= discount_amount <= subtotal`).
    - `taxable_base = subtotal - discount_amount`.
    - **B2B Tax Rule (strict backend enforcement!):**
      - If `$customer['customer_type'] === 'organization'`: allow manual `tax_percent` (`0.00` to `100.00`, max 2 decimals; default `0.00`).
      - If `$customer['customer_type'] === 'individual'`: **reject non-zero `tax_percent` with `ValidationException`** (or strictly enforce `0.00` — choose **strictly enforce `0.00` AND ignore/reject tampered non-zero > 0**: return `ValidationException` «مالیات فقط برای فاکتورهای سازمانی قابل ثبت است» when explicitly submitted `> 0`, so both honest UI and security tests behave predictably!).
      - `tax_amount = (int) round($taxable_base * ($tax_percent / 100))`.
    - `shipping_fee >= 0` (defaults to selected shipping method's `default_fee`, editable).
    - `grand_total = $taxable_base + $tax_amount + $shipping_fee`.
    - Payment status: `unpaid` (`paid_amount = 0`), `partial` (`0 < paid_amount < grand_total`), `paid` (`paid_amount = grand_total`).
  - **Create (`create(array $actor, array $data)`):**
    - Verifies `CustomerPolicy::canCreateInvoiceFor($actor, $customer)` (Rep A CANNOT create an invoice for Rep B's customer!).
    - Validates at least 1 line item; loads active non-deleted products from DB (never trusts client-submitted SKU/name/unit snapshots; unit price may be overridden from suggested tier price if `>= 0`).
    - Records immutable snapshots: `customer_name_snapshot`, `customer_type_snapshot`, `customer_phone_snapshot`, `salesperson_id = $customer['assigned_to']` (or `$actor['id']` for rep — since for rep both match), `salesperson_name_snapshot`, `currency_code` (from `settings.currency_code`), `shipping_method_name_snapshot`, and per-item `product_sku_snapshot`, `product_name_snapshot`, `product_unit_snapshot`.
    - Runs inside `Database::transaction()` (write transaction):
      - If `doc_type === 'proforma'`: `status = 'draft'`, generates `PRF-...` number, **does NOT deduct stock**.
      - If `doc_type === 'invoice'`: `status = 'finalized'`, `finalized_at = now_utc()`, generates `INV-...` number, calls `InventoryService::deductItems(..., 'invoice_deduct', 'invoice', $invoiceId, $actor['id'])`.
      - Writes `audit_logs` (`invoice.created`).
  - **Update Draft Proforma (`updateProforma()`):** Only allowed when `doc_type === 'proforma' && status === 'draft'` and authorized (`invoices.edit_all` or own `invoices.edit_own`). Recalculates totals & replaces items; logs `invoice.updated`.
  - **Convert Proforma -> Finalized Invoice (`finalizeProforma()`):** Atomic transaction: checks `proforma` + `draft` + RBAC; re-validates products exist & deducts stock via `InventoryService::deductItems()`; assigns new sequential `INV-...` number; sets `doc_type = 'invoice'`, `status = 'finalized'`, `finalized_at = now_utc()`; logs `invoice.finalized`.
  - **Cancel Invoice (`cancel()`):** Requires `invoices.cancel_all` (admin/manager only). Atomic transaction: if `status === 'finalized'` and `doc_type === 'invoice'`, restores exact quantities via `InventoryService::restoreItems(..., 'invoice_cancel', 'invoice', $id, $actor['id'])`; if `proforma` `draft`, marks `cancelled` without touching stock. Prevents double-cancel (`ConflictException`). Requires `cancel_reason`. Logs `invoice.cancelled`.
  - **Update Payment / Shipping Status (`updatePaymentAndDelivery()`):** Updates `payment_status`, `paid_amount`, `tracking_code`, `delivery_status` (`pending`, `preparing`, `shipped`, `delivered`, `returned`) on non-cancelled invoices (RBAC-checked); logs `invoice.updated`.
- **Controller (`app/Controllers/InvoiceController.php`) & Routes:**
  - `GET /invoices` (list with filters: `q` number/customer, `doc_type`, `status`, `payment_status`, `channel`, Jalali date `from`/`to`, `salesperson_id` for managers; RBAC-scoped).
  - `GET /invoices/create`, `POST /invoices`.
  - `GET /invoices/{id}` (detail view with items, totals, payment/delivery update form, convert-to-invoice button for proforma, cancel modal for managers, links to Print A4 / Print Thermal / Download PDF).
  - `GET /invoices/{id}/edit`, `POST /invoices/{id}` (draft proforma only).
  - `POST /invoices/{id}/finalize`.
  - `POST /invoices/{id}/cancel`.
  - `POST /invoices/{id}/fulfillment` (payment + tracking + delivery status).
- **Views (`app/Views/invoices/`):** `index.php`, `form.php` (Alpine.js dynamic line items, product autocomplete calling `/api/v1/products/search`, customer picker calling `/api/v1/customers/search`, auto-fill tier price based on channel, shows manual `tax_percent` input **only** when selected customer is `organization`, auto-fills shipping fee on method selection, live subtotal/discount/tax/grand_total preview), `show.php`.

## 🚫 Out of Scope (خارج از محدوده)
- No printable A4/Thermal HTML views or mPDF generation (`P1-T12`).
- No installment plans or Sayadi checks (Phase 2 `FR-14`).
- No automatic loyalty tier recalculation or tier discounts (Phase 2 `FR-06`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `InvoiceCalculationTest`: Line discounts, invoice discount, B2B manual tax % applied to `subtotal - discount` (e.g. `subtotal=1,000,000`, `discount=200,000`, `tax=10%` -> `tax=80,000`, `shipping=50,000` -> `grand_total=930,000`), rounding accuracy, rejects `discount > subtotal`, rejects `tax_percent > 0` for `individual` customer, rejects `tax_percent > 100` or `< 0`.
- **Integration / API & Security Tests:**
  - `InvoiceLifecycleTest`:
    - Create `proforma`: gets `PRF-...`, stock unchanged, can be edited.
    - Convert `proforma` to `invoice`: gets `INV-...`, stock deducted accurately, `inventory_movements` recorded, cannot be edited as draft anymore.
    - Create `invoice` directly with insufficient stock: fails with `ConflictException`, zero rows created in `invoices`/`invoice_items`, zero stock changed, sequence not corrupted.
    - Cancel `finalized` `invoice`: restores exact stock, logs `invoice_cancel` movement & `audit_logs`; cancelling a second time throws `ConflictException` and does NOT double-restore stock!
    - Cancel `draft` `proforma`: marks `cancelled`, does NOT alter stock.
    - Sequential numbering increments cleanly (`00001`, `00002`, ...) per `(doc_type, jalali_year)`.
    - Snapshots preserved: after editing product name/price and changing `settings.currency_code`, existing invoice retains original snapshot values and currency.
  - `InvoiceRbacSecurityTest`:
    - Rep A CANNOT create invoice for Rep B's customer (`403`).
    - Rep A CANNOT view Rep B's invoice (`404`/`403`) or see it in `GET /invoices`.
    - Rep A CANNOT cancel any invoice (`403`).
    - Forging `tax_percent=9` in POST for an `individual` customer is rejected (`422` / `ValidationException`).
    - Forging `salesperson_id` or `grand_total` in POST is ignored (always recomputed server-side).
- **UI / E2E / Manual Checks:**
  - Create a proforma for an individual customer (verify tax input is hidden), create a finalized invoice for an organization customer with 10% manual tax, verify stock decreases and shipping tracking code updates.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] صدور پیش‌فاکتور (بدون کسر موجودی)، فاکتور قطعی (با کسر اتمیک موجودی و شماره ترتیبی)، تبدیل پیش‌فاکتور به قطعی و ابطال (با برگشت دقیق موجودی و جلوگیری از ابطال مضاعف) کاملاً کار کنند.
- [x] مالیات برای مشتریان حقیقی در بک‌اند همواره ۰٪ (و ارسال مقدار غیرصفر رد) شود و برای مشتریان سازمانی به‌صورت دستی (۰–۱۰۰٪) روی `جمع کل پس از تخفیف` محاسبه گردد.
- [x] تمام مبالغ (جمع ردیف، جمع کل، مالیات، مبلغ نهایی) منحصراً در سمت سرور محاسبه شوند و دستکاری کلاینت بی‌اثر باشد.
- [x] اسنپ‌شات مشتری، فروشنده، محصول، روش ارسال و واحد پول روی فاکتور ذخیره و در برابر تغییرات بعدی مصون باشد.
- [x] روش ارسال، هزینه ارسال، کد رهگیری و وضعیت ارسال/پرداخت قابل ثبت و ویرایش باشد.
- [x] ایزولاسیون RBAC روی تمام مسیرهای فاکتور (شامل عدم امکان صدور فاکتور برای مشتری فروشنده دیگر) برقرار باشد.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/InvoiceSequenceRepository.php`, `app/Repositories/InvoiceRepository.php`, `app/Services/InvoiceService.php`, `app/Controllers/InvoiceController.php`, `app/Views/invoices/{index,form,show}.php`, `app/bootstrap.php`, `app/routes.php`, `tests/Integration/InvoiceLifecycleAndSecurityTest.php`.
- **Test Results:** `php -l` تمام ۱۰ فایل OK؛ `tests/run.php`: `65/65` پاس (`760` assertion).
- **Notes / Risks:** شماره‌گذاری با `insertIgnoreKeyword()` و `forUpdateClause()` داخل `writeTransaction()` انجام می‌شود؛ در صورت کمبود موجودی کل تراکنش (شامل شماره فاکتور و اقلام) Rollback می‌شود.
