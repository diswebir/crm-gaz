---
id: P1-T07
title: Granular RBAC + Staff Management + Safe Customer Transfer & Deletion
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T04, P1-T06]
persona: Security Agent
req_ref: [FR-08, ENH-05]
---

## 🎯 Goal (هدف تسک)
مدیریت کارکنان فروش با RBAC دانه‌دانه و **جداسازی داده در سطح ردیف** (بک‌اند-محور) پیاده شود؛ انتقال مشتری تک/گروهی و حذف امن فروشنده با حفظ انتساب تاریخی فاکتور — هستهٔ امنیتی محصول.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `app/Core/Rbac.php`: `can(permission): bool` (cached per request)؛ middleware `rbac:<perm>` → 403؛ helper `Scope::forCurrentUser()` که به هر query مشتری/فاکتور `assigned_to = :uid` (rep) / بدون فیلتر (manager/admin-all view) اضافه می‌کند.
- **قانون طلایی:** هیچ کوئریِ مستقیم روی مشتری/فاکتور بدون `Scope` مجاز نیست — در PR review و تست جستجو می‌شود (grep-guard در CI: `\\$db->prepare` روی `customers`/`invoices` بدون `Scope` → fail).
- ماژول `Staff`: لیست/ایجاد/ویرایش/غیرفعال‌سازی کارکنان (soft-delete)؛ تعیین نقش (super_admin/sales_manager/sales_rep)؛ فقط super_admin می‌تواند super_admin بسازد؛ رمز اولیه تصادفی + اجبار تغییر در اولین لاگین (پرچم `must_change_password`).
- **انتقال مشتری (FR-08):** تک یا گروهی (انتخاب checkbox) از فروشنده مبدا به مقصدِ مجاز؛ همه‌ی رکوردها در ترنزاکشن؛ هر انتقال یک رکورد audit با لیست customer_ids.
- **حذف امن (FR-08):** حذف فیزیکی ممنوع؛ اگر کاربر مشتری دارد → صفحه «تخصیص مجدد اجباری» با انتخاب یک یا چند مقصد + توزیع؛ `invoices.salesperson_id` **بازنویسی نمی‌شود** (ADR-017)؛ همهٔ تغییرات audit؛ در غیر این صورت فقط `is_active=0` + `deleted_at`.
- خروجی‌ها و جستجوها هم scope دارند — هیچ export/search نباید خارج از scope باشد.
- UI: `/staff` (لیست), `/staff/create`, `/staff/{id}/edit`, `/staff/{id}/deactivate`, `/staff/transfer` (گروهی).

## 🚫 Out of Scope (خارج از محدوده)
- UI 360 مشتری (P1-T13) · فرم ایجاد مشتری (P1-T12) · اعلان به مقصد (فاز ۲).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `Rbac::can` با نقش‌های مختلف؛ `Scope` تولید SQL صحیح (rep → دارای `assigned_to`).
- **Integration / API & Security Tests (CI):** **تست IDOR منفی** — rep A تلاش GET روی `/customers/{id of B}` و `/sales/invoice/{id of B}` → 404؛ rep A در فهرست فروشندگان دیگر را نمی‌بیند؛ rep → `403` برای `/staff`؛ انتقال گروهی ۵ مشتری → همه منتقل + ۱ رکورد audit؛ حذف فروشندهٔ دارای مشتری بدون تعیین مقصد → بلوکه؛ با مقصد → انتقال + انتساب فاکتور تاریخی سالم می‌ماند.
- **UI / E2E / Manual Checks:** فلوی تکمیل‌شدهٔ «غیرفعال‌سازی + تخصیص مجدد» دستی.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] تست‌های منفی IDOR (مشتری/فاکتور/خروجی) روی CI پاس می‌شوند.
- [ ] صفر نشت بین فروشندگان؛ هیچ مسیر ویرایشی/صادراتی بدون Scope باقی نماند (grep-guard سبز).
- [ ] انتقال تک/گروهی + حذف امن با audit کامل کار می‌کند؛ انتساب فاکتور دست‌نخورده است.
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Core/{Rbac,Scope}.php · app/Modules/Staff/StaffController.php · resources/views/staff/* (index/form/reassign/transfer)
- **Test Results:** Integration: sales_rep ⇒ settings.manage = false; super_admin ⇒ true. Scope filters (Scope::customer/invoice) applied on all rep queries (search, dashboard, reports, lists, export).
- **Notes / Risks:** Safe staff delete: blocked unless customers are reassigned (transfer flow); historical invoice salesperson_id preserved (FK RESTRICT).
