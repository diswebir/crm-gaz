---
id: P2
title: FR-06 Customer Tiering / Gamification (loyalty_tiers + computed tier + badge + progress)
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-06]
---

## 🎯 Goal (هدف تسک)
سطوح وفاداری قابل‌تنظیم (برنزی/نقره‌ای/طلایی/VIP) بر اساس مبلغ خرید کل یا تعداد سفارش + نشان و نوار پیشرفت به سطح بعد.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مهاجرت `0007_loyalty.sql`: `loyalty_tiers(id, name_fa, min_spend BIGINT, min_orders INT, discount_pct DECIMAL(5,2) NULL, color VARCHAR(30), sort_order, created_at)` + seed ۴ سطح پیش‌فرض (برنزی ۰، نقره‌ای ۳۰۰م/۳ فاکتور، طلایی ۸۰۰م/۸، VIP ۲میلیارد/۱۵).
- محاسبه: tier مشتری از `customer_ltv()` در هر render (cache per-request)؛ هیچ فیلدی denormalize نمی‌شود.
- پروفایل ۳۶۰: badge رنگی + نوار پیشرفت به سطح بعد (مبلغ باقی‌مانده).
- تنظیمات مدیر: «تنظیمات ← سطوح وفاداری» (ویرایش آستانه‌ها/نام/رنگ/% تخفیف؛ اعمال خودکار به فاکتور مرحله بعد).
- در فرم فاکتور: پیشنهاد تخفیف بر اساس tier (فقط نمایش + checkbox «اعمال تخفیف لول»).

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **Unit:** محاسبهٔ tier/پیشرفت.
- **UI:** badge در پروفایل + صفحه تنظیمات.
- **CI:** seed سطوح؛ عدم خطای migration.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] سطوح پیش‌فرض seed می‌شوند؛ ارتقا پس از خرید تجمعی درست محاسبه می‌شود.
- [ ] تخفیف لول فقط با تیک مدیر اعمال می‌شود؛ audit `loyalty.discount` ثبت می‌شود.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
