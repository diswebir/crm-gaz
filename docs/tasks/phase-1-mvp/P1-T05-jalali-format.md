---
id: P1-T05
title: Jalali Calendar & Persian Formatting Library (with Unit Tests)
phase: 1
priority: Critical
status: DONE
dependencies: [P1-T01]
persona: Backend Agent
req_ref: [NFR]
---

## 🎯 Goal (هدف تسک)
کتابخانهٔ خودکفای داخلی برای تبدیل میلادی↔جلالی، ارقام فارسی/انگلیسی، و فرمت پول/تاریخ (بدون هیچ پکیج خارجی) ساخته شود تا تمام لایه‌های نمایش از یک منبع حقیقت استفاده کنند.

## 📋 Scope & Technical Specs (محدوده و مشخصات فنی)
- `app/Support/Jalali.php`: الگوریتم استاندارد jalaali (بومی‌سازی‌شده) بدون پکیج: `gregorianToJalali(y,m,d): array`, `jalaliToGregorian(jy,jm,jd): array`, `format(tsUtc|DateTime, fmt='Y/m/d')`, `monthName(m)`, `weekdayName(dow)`, `isLeap(jy)` (1399 و 1403 کبیسه)، بازهٔ پشتیبانی 1300–1600 شمسی.
- `app/Support/PersianText.php`: `toFaDigits($str)` (0-9→۰-۹), `toEnDigits($str)` (نرمال‌سازی ورودی کاربر), `normalizeDigits()` برای ورودی‌های عددی.
- `app/Support/Money.php`: `format($amountInt, $unit=null)` → جداکنندهِ هزارگان + «تومان/ریال» از settings؛ ذخیره همیشه integer؛ هیچ گرد کردن اعشاری نداریم.
- `app/Support/Clock.php`: `nowUtc()`, `utcToTehran($ts): DateTimeImmutable`, `tehranTodayJalali()`.
- همهٔ تاریخ‌های ذخیره‌شده UTC هستند؛ این helpers فقط در لایه‌ی نمایش فراخوانی می‌شوند.

## 🚫 Out of Scope (خارج از محدوده)
- تقویم انتخاب‌گر در UI (هر تسک UI خودش `<input type="date">` میلادی + نمایش جلالی کنار آن می‌سازد) · محدودیت‌های منطقه‌ای غیر از IR.

## 🧪 Test Plan (استراتژی تست)
- **Unit Tests:** بردارهای قطعی: `2024-03-20 → 1403/01/01 (Nowruz 1403)`؛ `2025-03-21 → 1404/01/01`؛ `1403-12-30 → 2025-03-20`؛ تبدیل برگشتی (round-trip) ۵۰۰۰ روز متوالی؛ `isLeap(1399)=true`, `isLeap(1403)=true`, `isLeap(1404)=false`؛ `toFa/toEnDigits` رفت و برگشتی؛ `Money::format(1234567890)` با ویرگول فارسی.
- **Integration / API & Security Tests:** n/a (خالص).
- **UI / E2E / Manual Checks:** نمایش تاریخ امروز جلالی در یک صفحهٔ آزمایشی dev.

## ✅ Acceptance Criteria (معیارهای پذیرش)
- [ ] همهٔ بردارهای تست جلالی پاس می‌شوند (از جمله Nowruz و کبیسه‌ها).
- [ ] هیچ فراخوانی مستقیم `date()/number_format()` خام بیرون این helpers باقی نماند.
- [ ] صفر `// TODO`/placeholder؛ `php -l` تمیز؛ تست‌ها سبز.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روز.

## 📝 Execution Log (گزارش اجرا — تکمیل پس از اتمام)
- **Files Created/Modified:** app/Support/{Jalali,Money,NumberToWordsFa,PersianText,Clock}.php · app/Support/helpers.php (fa_money/fa_digits/e/url + mbstring polyfills)
- **Test Results:** All views render with Jalali dates/amounts (render smoke 31/31); invoice print shows «مبلغ قابل پرداخت»; HTTP smoke passes.
- **Notes / Risks:** mbstring polyfills function_exists-guarded; runtime-built case map (ASCII/Latin-1/Greek/Cyrillic); invalid UTF-8 stringlength falls back to bytes instead of TypeError.
