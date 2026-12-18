---
id: P1-T10
title: Customer 360° Profile & Notes
phase: 1
priority: High
status: DONE
dependencies: [P1-T09]
persona: Frontend Agent
req_ref: [FR-03, ENH-08]
---

## 🎯 Goal (هدف تسک)
ایجاد صفحه **شناسنامه جامع مشتری (پروفایل ۳۶۰ درجه)** (`FR-03`) شامل مشخصات هویتی، محاسبه خودکار مدت زمان عضویت، تاریخ تولد شمسی، کارت‌های شاخص خرید (LTV، تعداد سفارش، میانگین سبد، مانده پرداخت‌نشده)، تاریخچه فاکتورها و بخش ثبت یادداشت‌ها/تعاملات با رعایت کامل RBAC.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **Repository & Service:**
  - `app/Repositories/CustomerNoteRepository.php`: `listByCustomer(int $customerId, int $limit, int $offset)`, `create()`, `softDelete()`, `findById()`.
  - `app/Services/CustomerProfileService.php`:
    - Loads customer via `CustomerRepository::findById($id, $authz->customerScope($actor))` (throws `NotFoundException` if outside scope).
    - Computes summary stats strictly from non-deleted `invoices` for that customer:
      - `total_spend` (LTV): `SUM(grand_total)` where `doc_type = 'invoice' AND status = 'finalized'`.
      - `order_count`: `COUNT(*)` where `doc_type = 'invoice' AND status = 'finalized'`.
      - `avg_order_value`: `$orderCount > 0 ? round($totalSpend / $orderCount) : 0`.
      - `unpaid_balance`: `SUM(GREATEST(0, grand_total - paid_amount))` (using portable `CASE WHEN grand_total > paid_amount THEN grand_total - paid_amount ELSE 0 END`) where `doc_type = 'invoice' AND status = 'finalized' AND payment_status != 'paid'`.
      - `last_purchase_at`: `MAX(issued_at)` of finalized invoices (displayed in Jalali).
    - Computes **automatic membership duration** via `Jalali::membershipDuration($customer['created_at'])` (plus exact Jalali registration date).
    - Note on historical invoices after transfer: When Customer X is transferred from Rep A to Rep B, Rep B sees Customer X's 360° profile including Customer X's purchase history **on the profile** (so Rep B can serve the customer), while each invoice row preserves the original `salesperson_name_snapshot` and Rep A's historical sales KPI stays intact. *(If Rep A no longer owns Customer X, Rep A can NO LONGER view Customer X's 360° profile.)*
    - Loads paginated invoice list (`invoices` for this customer) and recent `customer_notes`.
  - `addNote(array $actor, int $customerId, string $body)` & `deleteNote(array $actor, int $customerId, int $noteId)`: Enforces `CustomerPolicy::canView/canEdit`; `deleteNote` allowed only for note author or `super_admin`/`sales_manager`; logs `customer_note.created`/`deleted` in `audit_logs`.
- **Controller Routes (`CustomerController`):**
  - `GET /customers/{id}` — 360° profile page.
  - `POST /customers/{id}/notes` — add note (CSRF + RBAC).
  - `POST /customers/{id}/notes/{noteId}/delete` — delete note (CSRF + RBAC).
- **View (`app/Views/customers/show.php`):**
  - Header: Avatar/initials, full name (+ company name if B2B), type & channel badges, quick action buttons («ثبت فاکتور جدید» linking to `/invoices/create?customer_id={id}`, «ویرایش مشتری», «انتقال مشتری» modal for `customers.transfer`).
  - 4 KPI cards: مجموع خرید (LTV)، تعداد سفارش قطعی، مانده تسویه‌نشده، مدت عضویت (همراه تاریخ ثبت شمسی).
  - Two-column responsive layout:
    - Right (RTL primary): Tabs/sections for «تاریخچه فاکتورها و پیش‌فاکتورها» (empty state when none) and «یادداشت‌ها و تعاملات» (add-note form + timeline with Jalali date/time & author name snapshot).
    - Left (RTL sidebar card): Full identity & contact card (موبایل، تلفن دوم، کد ملی، تاریخ تولد شمسی، ایمیل، استان/شهر، آدرس، کد پستی، روش ارسال پیش‌فرض، کارشناس مسئول).
  - Zero fake/placeholder widgets for loyalty tier or checks (those arrive in Phase 2 `FR-06` and `FR-14`).

## 🚫 Out of Scope (خارج از محدوده)
- No loyalty tier badge / progress bar (Phase 2 `FR-06`).
- No installment/check status panel (Phase 2 `FR-14`).
- No scheduled follow-up reminders/dates (Phase 2 `ENH-08`).
- No organizational credit limit / authorized contacts (Phase 2 `FR-13`).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:**
  - `CustomerProfileServiceTest`: LTV & order count exclude `proforma`, `draft`, `cancelled`, and soft-deleted invoices; `avg_order_value` handles 0 orders without division-by-zero; `unpaid_balance` sums `grand_total - paid_amount` accurately for `partial` and `unpaid`.
- **Integration / API & Security Tests:**
  - `CustomerProfileSecurityTest`:
    - Rep A can view own customer profile and post a note.
    - Rep A CANNOT `GET /customers/{repB_cust_id}` or `POST /customers/{repB_cust_id}/notes` (`404`/`403`).
    - Rep A CANNOT delete a note authored by another user on a customer (`403`), whereas `super_admin` can.
    - XSS check: Note body `<script>alert(1)</script>` is stored safely and escaped via `e()` on render.
    - After transferring Customer 1 from Rep A to Rep B, Rep A receives `404` on `/customers/1`, while Rep B sees Customer 1's profile and prior finalized invoice with `salesperson_name_snapshot` = Rep A.
- **UI / E2E / Manual Checks:**
  - View 360° profile on desktop & mobile widths, verify RTL alignment, membership duration text, Jalali dates, empty invoice state, and adding a note.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [x] پروفایل ۳۶۰ درجه تمام مشخصات هویتی، تاریخ تولد شمسی، مدت عضویت خودکار، روش ارسال پیش‌فرض، کارت‌های KPI، تاریخچه فاکتورها و یادداشت‌ها را نمایش دهد.
- [x] محاسبه LTV و تعداد سفارش فقط فاکتورهای قطعی (`finalized` `invoice`) را شامل شود و پیش‌فاکتور/ابطال‌شده را حساب نکند.
- [x] ایزولاسیون RBAC روی مشاهده پروفایل و ثبت/حذف یادداشت به‌طور کامل رعایت شود و XSS مسدود گردد.
- [x] هیچ ویجت یا عدد ساختگی برای وفاداری یا چک در صفحه قرار نگیرد.
- [x] تمام تست‌های جدید و قبلی پاس شوند؛ بدون `// TODO` یا placeholder.
- [x] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی شوند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** `app/Repositories/CustomerNoteRepository.php`, `app/Services/CustomerProfileService.php`, `app/Controllers/CustomerController.php` (`show`, `addNote`, `deleteNote`), `app/Views/customers/show.php`, `app/bootstrap.php`, `app/routes.php`, `assets/css/app.css` (rebuilt), `tests/Integration/CustomerProfileAndNotesTest.php`.
- **Test Results:** `npm run build:css` succeeded (`assets/css/app.css` 38K, total `assets/` 568K); `php -l` passed on all 137 PHP files; `php tests/run.php` -> `62 passed, 0 failed, 62 total | Assertions: 709`; all 13 Batch 3 routes rendered HTTP 200 with zero warnings under strict `ErrorException` handler; zero `TODO`/`FIXME` and zero external CDN references.
- **Notes / Risks:** KPI aggregation uses portable SQL (`CASE WHEN`) excluding `proforma`, `draft`, `cancelled`, and soft-deleted invoices. Post-transfer profile access allows the new owner to view the customer's historical invoices (with original `salesperson_name_snapshot`) while returning `404` to the former owner.
