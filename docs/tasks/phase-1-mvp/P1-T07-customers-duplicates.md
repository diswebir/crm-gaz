---
id: P1-T07
title: Customers, Basic Organizations, and Duplicate Detection
phase: 1
priority: Critical
status: TODO
dependencies: [P1-T06]
persona: Backend Agent
req_ref: [FR-02, FR-03, FR-13, ENH-03]
---

## 🎯 هدف (Goal)
مدیریت مشتری فردی و سازمانی را با مالکیت فروشنده و اعتبارسنجی ایرانی فراهم کن. تشخیص مشتری تکراری باید از ثبت ناسازگار جلوگیری کند، بی‌آنکه اطلاعات مشتری فروشندهٔ دیگر را افشا کند.

## 📋 محدوده و مشخصات فنی (Scope & Technical Specs)
- Implement customer create/read/update/soft-delete with channel, assigned salesperson, registration timestamp, notes, phone(s), address(es), birth date, and individual/organization type.
- Add organization basics required for Phase 1 invoices: company name, national ID, economic code/registration number where available, and authorized contact name/phone. Defer credit limits, checks, and installment plans.
- Validate Iranian mobile format, postal code, and National ID checksum server-side; normalize identifiers before comparison.
- Implement privacy-safe duplicate detection for normalized phone/National ID. A restricted rep receives only a generic warning; never expose the other owner's name, customer data, or record count. Manager/Super Admin may resolve or override through an audited path.
- Apply RBAC scope to all customer routes and preserve soft-deleted records for history.

## 🚫 خارج از محدوده (Out of Scope)
- واردسازی گروهی Excel، segmentation پیشرفته، loyalty tiers، ارسال پیام، و پروفایل کامل با محاسبات خرید در تسک P1-T14 هستند.

## 🧪 برنامهٔ آزمون (Test Plan)
- **Unit Tests:** Iranian phone/postal/National ID validation, identifier normalization, and duplicate decision rules.
- **Integration / API & Security Tests:** Rep A cannot enumerate Rep B customers; duplicate match returns generic response; manager override is audited; soft delete preserves invoice-safe references.
- **UI / E2E / Manual Checks:** Persian customer/org forms, Jalali birth date input, inline validation, and accessible duplicate warning.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مشتری فردی و سازمانی با مالک مشخص ایجاد و ویرایش شود.
- [ ] National ID checksum، موبایل و کدپستی در backend اعتبارسنجی شوند.
- [ ] نتیجهٔ duplicate برای کاربر غیرمجاز هیچ مشخصه‌ای از مشتری دیگر افشا نکند.
- [ ] حذف مشتری soft delete باشد و داده برای تاریخچهٔ فاکتور باقی بماند.
- [ ] هیچ `TODO`، placeholder، خطای lint یا type-check در بخش تکمیل‌شده باقی نماند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:** در انتظار اجرا.
- **Test Results:** هنوز اجرا نشده.
- **Notes / Risks:** رفتار نهایی override برای شمارهٔ مشترک خانوادگی/سازمانی باید با داده‌های واقعی آزموده شود؛ هر override باید مجوز مدیر داشته باشد.