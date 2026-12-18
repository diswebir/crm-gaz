---
id: P1-T06
title: انتقال مشتری، بازاستقرار امن کارمند و لاگ ممیزی
phase: 1
priority: High
status: TODO
dependencies: [P1-T05]
persona: Backend
req_ref: [FR-08, ENH-05]
---

## 🎯 Goal (هدف تسک)
ابزارهای مدیریتی FR-08 را کامل کنیم: انتقال تکی/گروهی مشتریان بین فروشنده‌ها، غیرفعال‌سازی امن کارمند بدون مشتری یتیم (بازاستقرار به یک یا چند مقصد) با حفظ انتساب تاریخی فاکتورها، و ثبت همه این عملیات‌ها در **لاگ ممیزی تغییرناپذیر (ENH-05)**.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- **انتقال مشتری (FR-08):**
  - `POST /admin/customers/{id}/transfer` — مقصد: یکی از کاربران واجد شرایط (super_admin همه را می‌بیند؛ manager فقط تیم خودش).
  - `POST /admin/customers/bulk-transfer` — انتخاب گروهی از لیست (چک‌باکس + «انتقال گروهی»)؛ مقصد یکسان؛ اعمال در **یک تراکنش**؛ خروجی تعداد موفق/ناموفق فارسی.
  - محدودیت: مقصد نمی‌تواند مشتری خارج scope خودش را بگیرد (بررسی scope مقصد)؛ مقصد غیرفعال/حذف‌شده رد می‌شود.
- **غیرفعال‌سازی/حذف امن کارمند (FR-08):**
  - `POST /admin/staff/{id}/deactivate` جریان چندمرحله‌ای (Wizard کوچک در UI):
    1. بررسی: آیا مشتری فعال منتسب دارد؟ (بله → اجبار بازاستقرار؛ خیر → تأیید نهایی).
    2. **بازاستقرار:** انتخاب مقصد (یکی) **یا تقسیم گروهی**: فرم با فهرست مشتریان + چک‌باکس و مقصدِ هرگروه (یا چند مقصد با «تقسیم مساوی/دستی»). حداقل: چند مقصد + انتخاب دستی گروه‌ها.
    3. اعمال در یک تراکنش: `customers.assigned_to` مقصد(ها) + `users.active=0` (و `deleted_at` در حذف نرم).
  - **حفظ انتساب تاریخی:** `invoices.created_by` و تاریخچه `stock_moves.user_id` **هرگز** تغییر نمی‌کنند (تست صریح).
  - جلوگیری از «یتیم شدن»: هیچ مشتری فعالی با `assigned_to=null` پس از عملیات باقی نمی‌ماند (مگر اینکه از ابتدا unassigned بوده باشد — ایجاد مشتری توسط rep همیشه self-assign است).
- **لاگ ممیزی (ENH-05):**
  - `Services/AuditService.php`: `log(action, entityType, entityId, summary_fa, before, after)` — ذخیره `user_id` (کاربر فعلی session)، IP، User-Agent، JSON قبل/بعد.
  - `before/after` فقط فیلدهای تغییریافته (diff سطح فیلد).
  - فراخوانی‌ها در همین تسک: `customer.transfer`, `customer.bulk_transfer`, `staff.deactivate`, `staff.reassign`, `staff.delete`, `staff.create`, `staff.update` — **نقطه شروع:** فراخوانی در T10 (invoice.create/update/void) و T07 (product.price_change) و T04/T12 (settings.change) اضافه می‌شود.
  - **تغییرناپذیری:** مدل `AuditLogModel` هیچ `update/delete` ندارد؛ جدول بدون `updated_at`؛ مجوز نوشتن فقط سرویس؛ هیچ رابط حذف/ویرایش در UI ندارد (فقط لیست فیلترشدنی).
  - UI: `/admin/audit` (permission `audit.view` — super_admin + manager فقط‌مشاهده): فیلتر بر اساس اکشن/تاریخ/کاربر/شناسه؛ جدول فارسی.
- تراکنش‌ها: `db->transStart/transComplete` روی هر عملیات چندمرحله‌ای؛ خطا → rollback + پیام فارسی.

## 🚫 Out of Scope (خارج از محدوده)
- ثبت audit برای تغییرات قیمت/فاکتور/تنظیمات — فراخوانی‌هایشان در تسک‌های مربوطه (فقط سرویس و قالب عمومی همین‌جا).
- بازگردانی (undo) عملیات audit — فقط خواندن.
- اعلان تلگرام انتقال (ADR-005 حذف کرده).

## 🧪 Test Plan (استراتژی تست)
- **Feature:** `tests/feature/CustomerTransferTest.php` — انتقال تکی (تغییر `assigned_to` + audit ردیف)، انتقال گروهی ۱۰ تایی در یک تراکنش، مقصد غیرمجاز → 422/404 بدون تغییر داده.
- **Feature:** `tests/feature/StaffDeactivationTest.php`:
  - کارمند بدون مشتری → غیرفعال‌سازی مستقیم + audit.
  - کارمند با مشتری بدون بازاستقرار → 422 با پیام «بازاستقرار الزامی است».
  - بازاستقرار چندمقصدی → صفر مشتری یتیم؛ `invoices.created_by` فروشنده قبلی **دست‌نخورده**؛ مشتریان به مقصد(ها) رسیدند؛ `active=0`.
  - حذف نرم (`deleted_at`) در حالت مجاز + audit.
- **Security:** `tests/feature/AuditLogTest.php` — rep دسترسی به `/admin/audit` ندارد (404)؛ ردیف audit با `POST` مستقیم به مسیر ناخواسته قابل تغییر/حذف نیست (هیچ route ای وجود ندارد + مدل update نمی‌پذیرد).
- **Unit:** `tests/unit/AuditDiffTest.php` — فقط فیلدهای تغییریافته در JSON؛ رمز/-hash هرگز در before/after ثبت نمی‌شود.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] سناریوهای بالا همه سبز؛ صفر مشتری یتیم پس از هر ترکیب بازاستقرار.
- [ ] تاریخچه فاکتورها پس از حذف/انتقال فروشنده ثابت می‌ماند (تست).
- [ ] لاگ ممیزی فقط‌خواندنی در UI؛ هیچ مسیر نوشتن/حذف ندارد.
- [ ] `php tests/run.php` سبز؛ بدون TODO/placeholder.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز شد.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
