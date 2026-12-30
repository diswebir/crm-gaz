---
id: P2
title: FR-10 Advanced Multi-Criteria Customer Filtering
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-10]
---

## 🎯 Goal (هدف تسک)
فیلترهای ترکیبی پیشرفتهٔ مشتریان: لول وفاداری، بازهٔ فروش، تعداد سفارش، ماه تولد، آخرین خرید، محصول خریداری‌شده، نوع (حقیقی/حقوقی).

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- گسترش `/customers/index`: پارامترها `tier,min_spend,max_spend,min_orders,birth_month,city,last_from,last_to,product_id,type` ترکیب‌شونده با فیلترهای قبلی (q/channel/city/date).
- `last_purchase` با JOIN روی invoices; `product` با EXISTS روی invoice_items.
- همه فیلترها جمع شونده + pagination؛ دکمهٔ «پاک‌سازی فیلترها».
- tier از P2-T04 می‌آید (اگر هنوز اعمال نشده باشد، بدون خطا فیلتر می‌شود).

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Integration:** هر فیلتر روی MySQL موقت جفت چک با fixture.
- **UI:** fixture با ترکیب فیلترها.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] فیلترهای ترکیبی برگشتی correct است؛ صفحهٔ خالی با پیام فارسی.
- [ ] فروشنده فیلترهای سایر فروشندگان را نمی‌بیند (scope حفظ می‌شود).

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
