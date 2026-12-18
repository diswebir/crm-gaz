---
id: P2-T07
phase: phase-2-full
title: Installment Sales, Sayadi Checks & Private Check Image Uploads
status: DONE
depends_on: [P2-T01]
requirements: [FR-14]
---

# P2-T07 — فروش قسطی، چک صیادی و آپلود خصوصی تصویر چک

## 🎯 هدف (Goal)
مدیریت کامل فروش قسطی و چکی روی فاکتورهای قطعی: تعریف برنامه اقساط با سررسید شمسی، ثبت چک با **شناسه صیادی ۱۶ رقمی**، تغییر وضعیت چک/قسط با همگام‌سازی خودکار `invoices.paid_amount`، و آپلود/سرو خصوصی تصویر چک با محافظت RBAC/IDOR.

## 🔧 مشخصات فنی (Technical Spec)
- **Repositories:** `InstallmentRepository` (`installment_plans`, `installments`), `CheckRepository` (`checks`, RBAC-scoped via `invoices.salesperson_id`).
- **Service:** `FinanceService` — creates installment plan (validates `down_payment + sum(installments) <= grand_total`), marks installment paid/unpaid, creates check (validates 16-digit `sayadi_id`, uploads optional image to `storage/uploads/private/checks/` using `Upload::store()`), transitions check status (`pending`, `cleared`, `bounced`, `returned`), and atomically recalculates `invoices.paid_amount` & `payment_status` inside `Database::writeTransaction()`.
- **Private Media (`MediaController::checkImage`):** `GET /media/checks/{id}/{filename}` — requires `AuthMiddleware`, verifies `InvoicePolicy::canView()` on the owning invoice, validates 32-hex filename + `realpath` inside `storage/uploads/private/checks/`, calls `$session->release()`.
- **Routes:** `GET /finance` (or `/checks`), `POST /invoices/{id}/installments`, `POST /installments/{id}/pay`, `POST /invoices/{id}/checks`, `POST /checks/{id}/status`.
- **Views:** `app/Views/finance/index.php` + installment/check panel in `app/Views/invoices/show.php` + sidebar link.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] ایجاد برنامه اقساط و پرداخت قسط باعث به‌روزرسانی دقیق `invoices.paid_amount` و `payment_status` شود.
- [ ] ثبت چک با اعتبارسنجی شناسه صیادی ۱۶ رقمی، و تغییر وضعیت به «پاس‌شده» یا «برگشتی» پرداخت فاکتور را اتمیک به‌روز کند.
- [ ] تصویر چک در مسیر خصوصی ذخیره شود و کارشناس فروش دیگر هنگام درخواست آن خطای `404`/`403` بگیرد.
- [ ] صفحه مرکزی اقساط و چک‌ها سررسیدهای نزدیک و چک‌های برگشتی را با رعایت RBAC نمایش دهد.
- [ ] تست‌های یکپارچگی و امنیتی پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
