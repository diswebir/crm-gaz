---
id: P2
title: FR-13 B2B / Organizational Sales — corporate profile, economic code, credit limit, org contacts
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-13]
---

## 🎯 Goal (هدف تسک)
پروفایل سازمانی کامل: شناسهٔ ملی، کد اقتصادی، شمارهٔ ثبت، اشخاص مجاز، سقف اعتبار + هشدار عبور از اعتبار و ماندهٔ معوقات در فاکتور سازمانی.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0008_b2b.sql`: ستون‌های جدید `customers`: `economic_code`, `registration_no`, `contact_persons` JSON, `credit_limit` BIGINT DEFAULT 0, `org_email`.
- فرم مشتری نوع organization: فیلدهای سازمانی + اشخاص مجاز (افزودن/حذف پویا) + سقف اعتبار (ریال/تومان همان واحد).
- پروفایل ۳۶۰: بلوک سازمانی + «سقف اعتبار» (مصرف‌شده = Σ فاکتورهای فعال paid/partialِ سازمان − دریافتی‌شده) با نوار؛ هشدار قرمز در فرم فاکتور اگر عبور کند (غیرمسدودکننده، با تأیید مدیر).
- جستجو: شناسه ملی/کد اقتصادی در suggest.
- گزارش: فاکتورهای سازمانی در `/reports` تجمیع شده (channel b2b از قبل موجود).

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Integration:** محاسبهٔ مصرف اعتبار با چند فاکتور.
- **UI:** فرم + بلوک سازمانی در پروفایل + هشدار فرم فاکتور.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] سازمانی ثبت/ویرایش می‌شود؛ عبور از سقف اعتبار هشدار می‌دهد؛ audit ثبت می‌شود.
- [ ] جستجو با شناسهٔ ملی سازمانی کار می‌کند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
