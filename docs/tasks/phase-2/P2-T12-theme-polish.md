---
id: P2
title: FR-18 Full polish of all 5 palettes × FR-15 dark/light refinement
phase: 2
priority: High
status: TODO
dependencies: []
persona: Backend Agent
req_ref: [FR-18]
---

## 🎯 Goal (هدف تسک)
پولیش کامل ۵ تم × ۲ حالت: کنتراست WCAG AA، فوکوس قابل دید، reduced-motion، اسکوربار و select هم‌رنگ، responsive جزییات، پرینت نهایی.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- مرور CSS متغیرها در app.css: مقادیر کنتراست برای هر ۱۰ ترکیب ≥۴٫۵ برای متن اصلی/۷ برای muted در حالت dark.
- `:focus-visible` برای همهٔ آیتم‌های تعاملی؛ `@media (prefers-reduced-motion: reduce)`.
- scrollbar/selection/placeholder/datalist/dropdown/select/date picker هماهنگ‌شده با پالت.
- جدول‌های ریسپانسیو (overflow-x) و فرم‌ها روی موبایل؛ پرینت A4 و 80mm دوباره چک می‌شود.
- هیچ آیکون/رنگی خارج از متغیرها (grep برای hex مستقیم).

## 🚫 Out of Scope (خارج از محدوده)
- موارد خارج از همین تسک؛ به تسک مربوطه مراجعه کنید.

## 🧪 Test Plan (استراتژی تست)
- **UI:** رندر fixture تمام صفحات با هر ۱۰ ترکیب (بررسی دستی CSS + fixture پارامتریک در render.php).
- **CI:** lint CSS (node --check برای js؛ css syntax با parser ساده).

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] هر ۱۰ ترکیب رندر بدون شکست چیدمان؛ placeholderها خوانا؛ فوکوس واضح.
- [ ] پرینت A4 و حرارتی بدون overlap در هر دو حالت.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:**
- **Test Results:**
- **Notes / Risks:**
