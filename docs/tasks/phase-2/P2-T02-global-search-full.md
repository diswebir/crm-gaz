---
id: P2
title: FR-04 Full Global Search v1.5 — unified palette (invoices, checks, organizations, staff) + Ctrl+K
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-04]
---

## 🎯 Goal (هدف تسک)
جستجوی یکپارچهٔ کامل Ctrl+K/Cmd+K با ناوبری کیبورد؛ ردیف‌های نتیجهٔ زنده با بخش‌بندی (مشتری/محصول/فاکتور/چک/کارمند) و scope ردیفی کامل.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `/search/suggest` توسعه می‌یابد: نامزدهای چک‌های صیادی، سازمان‌ها (customers type=organization)، کارکنان (فقط مدیر) + فاکتورها (find by number/suffix).
- هر بخش حداکثر ۴ نتیجه؛ کلیک/Enter → مقصد.
- Palette مبتنی بر `<dialog>`/overlay بومی در layout: Ctrl/Cmd+K باز/بسته، خوداکشن «صفحه جستجوی کامل» با Enter خالی.
- scope: sales_rep فقط مشتری/فاکتور خودش؛ چک‌ها از طریق مشتری scoped؛ کارکنان فقط staff.view.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Integration:** suggest برای نقش‌های مختلف scope رعایت کند.
- **UI:** palette fixture + keyboard hint.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] Ctrl+K در همه صفحات باز می‌شود؛ Escape می‌بندد؛ نتیجه با scope می‌آید.
- [ ] فروشنده، نتایج چک/فاکتور دیگران را نمی‌بیند.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
