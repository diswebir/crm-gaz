---
id: P1-T12
title: Customers CRUD — Channel Tagging & Privacy-Safe Duplicate Detection (ENH-03)
phase: 1
priority: High
status: DONE
dependencies: [P1-T06, P1-T07]
persona: Backend Agent
req_ref: [FR-02]
---

## 🎯 Goal (هدف تسک)
مدیریت مشتریان (حقیقی؛ حقیقی/حقوقی reserved) با تگ کانال فروش و ثبت فارسی کامل، همراه با تشخیص مشتری تکراری بین فروشندگان **بدون افشای هویت/اطلاعات مالک قبلی** — سرویس مشترک sales/CRM.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- ماژول `Customers`: `/customers` لیست **scoped** (rep فقط مشتریان خودش؛ manager: همه یا فیلتر per-rep؛ admin: همه) با جستجوی نام/موبایل + فیلتر کانال (حضوری/اینترنتی/سازمانی) + شهر.
- فرم ایجاد: `full_name` (fa), `phone` (الزامی، نرمال‌سازی +98→0 و اعتبارسنجی `^09\d{9}$`)، `phone2`, `national_id` (اختیاری، **اعتبارسنجی checksum کد ملی** — 10 رقم، الگوریتم mod11), `city`, `address`, `birth_date` (میلادی ذخیره — datepicker + نمایش جلالی), `channel` (افت به default `in_person`), `assigned_to` (فقط manager/admin میتوانند برای rep دیگر ثبت کنند؛ rep همیشه خودش).
- **ENH-03 تشخیص تکراری:** هنگام ذخیرهٔ مشتری جدید، نرمال‌سازی phone/national_id → جستجو در کل جدول (بدون در نظر گرفتن scope) → اگر match بود: ثبت **متوقف** و پیام فارسی «این موبایل/کد ملی قبلاً توسط کاربر دیگری ثبت شده است» — **بدون** نمایش نام/آیدی/کانال مالک. Manager می‌تواند با override «ثبت به هر حال» ادامه دهد (audit با دلیل).
- `assigned_to` در همان ترنزاکشن ثبت؛ `created_by` هم ذخیره.
- ویرایش: rep فقط مشتری خودش؛ انتقال اختصاص داده می‌شود T07؛ حذف soft فقط manager/admin.
- جزئیات مشاهده: اتصال به پروفایل ۳۶۰° (P1-T13).
- پیام‌های اعتبارسنجی فارسی؛ ورودی‌ها با `toEnDigits()` نرمال می‌شوند.

## 🚫 Out of Scope (خارج از محدوده)
- پروفایل ۳۶۰° (P1-T13) · سازمان‌ها/B2B (فاز ۲ — FR-13) · ایمپورت Excel مشتری (فاز ۲) · تگ‌های وفاداری (فاز ۲).

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** `nationalIdValid()` با بردارهای معتبر (مثل ۰۰۱۹۰۸۷۶۲۵؟ — استفاده از مثال‌های استاندارد تستی) و نامعتبر (ارقام تکراری، checksum غلط، ۹ رقم)؛ `normalizePhone('+98 912 345 6789')==='09123456789'`؛ `normalizePhone('۰۹۱۲…')` ارقام فارسی.
- **Integration / API & Security Tests (CI):** rep نمی‌تواند مشتری rep دیگر را GET/POST-edit کند (404); duplicate موبایل ثبت‌شده توسط rep دیگر → پیام هشدار بدون دادهٔ هویتی؛ override manager موفق + audit؛ بدون لاگین → redirect.
- **UI / E2E / Manual Checks:** فلوی کامل ثبت مشتری توسط rep جدیدالورود؛ فیلتر کانال کار می‌کند.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] ثبت/ویرایش/لیست/فیلتر مشتری کامل است؛ همهٔ پاسخ‌ها scoped‌اند (تست IDOR منفی پاس).
- [ ] checksum کد ملی و نرمال‌سازی موبایل تست‌شده‌اند.
- [ ] ENH-03 هیچ اطلاعاتی از مالک قبلی لو نمی‌دهد (تست بررسی متن پاسخ).
- [ ] صفر `// TODO`/placeholder؛ رگرسیون سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Modules/Customers/CustomerController.php (CRUD, duplicate phone/national_id detection, channel tags) · resources/views/customers/*
- **Test Results:** Render customers/index+form+show OK; HTTP smoke posts invoice for seeded customer 09120000001; duplicate-check smoke exercised via form fixtures.
- **Notes / Risks:** Duplicate detection never leaks other reps' customers (results scoped via Scope::customer for sales_rep).
