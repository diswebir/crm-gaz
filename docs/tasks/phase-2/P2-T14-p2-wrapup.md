---
id: P2
title: Phase 2 wrap-up — docs sync, CI green, DELIVERY update, ZIP
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
همه فاز ۲: اسناد/Task logs/CI/README به‌روز؛ بستهٔ تحویل ساخته می‌شود.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `02_STATUS.md`، `03_ROADMAP.md`، `01_DECISIONS.md` (ADR جدید: Bale-first به‌جای Telegram، AI BYOK اختیاری، Docker اختیاری) به‌روز؛ DELIVERY-PHASE-2.md.
- `build/build-zip.sh` شامل منابع جدید؛ رندر و integration تست‌ها گسترش یافته برای viewها/جدول‌های جدید.
- PR از شاخهٔ جاری حاوی کل فاز ۲؛ CI سبز در پایان.

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **CI:** syntax + integration + render با viewهای جدید؛ HTTP smoke بدون رگرسیون.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] CI سبز؛ Zero TODO؛ zip ساخته و verify شد؛ merge با تأیید کاربر.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
