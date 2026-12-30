---
id: P3-T04
phase: phase-3-qa
title: UI/UX, RTL/Responsive & 10-Theme WCAG Contrast Audit
status: DONE
depends_on: [P2-T12]
requirements: [FR-15, FR-18]
---

# P3-T04 — ممیزی UI/UX، راست‌چین/ریسپانسیو و کنتراست ۱۰ ترکیب تم

## 🎯 هدف (Goal)
تأیید اینکه هر ۵ پالت رنگی × ۲ حالت روشن/تیره (۱۰ ترکیب) از نظر خوانایی WCAG AA در متن عادی و بزرگ پاس شوند و رابط کاربری در RTL کامل و روی موبایل/تبلت/دسکتاپ سالم بماند.

## 🔧 مشخصات فنی (Technical Spec)
- **Contrast engine (تست خودکار):** `tests/Unit/ThemeContrastTest.php` متغیرهای `--color-*` هر بلوک `:root[data-theme=…]` و `:root.dark[data-theme=…]` در `resources/css/input.css` را Parse می‌کند، روشنایی نسبی (sRGB) و نسبت کنتراست WCAG را محاسبه می‌کند و برای جفت‌های متنی واقعی assert می‌گیرد:
  - `text` روی `bg`/`surface`/`primary-soft`/`accent-soft`، ‏`text-muted` روی `surface`/`bg`/`primary-soft`، ‏`primary-fg` روی `primary`/`accent`، ‏`primary` و `accent` روی `surface` → همه `>= 4.5` (متن عادی AA).
  - `--color-border` تزئینی است و از آستانهٔ متن مستثناست (ثبت در تست به‌عنوان Decorative).
- **RTL/Responsive static audit:** در Layoutها `dir="rtl"` و `lang="fa-IR"`، متا `viewport`، فونت محلی `Vazirmatn` (بدون CDN)، استفاده از کلاس‌های منطقی Tailwind (`ms-`/`me-`/`ps-`/`pe-`/`start-`/`end-`) به‌جای `ml-`/`mr-` چپ‌مطلق، و `@media print` سالم برای A4/حرارتی (`80mm`/`58mm`).
- **اصلاح در صورت نیاز:** هر جفتی زیر `4.5` با تنظیم حداقلی متغیر همان تم در `resources/css/input.css` اصلاح و CSS با `npm run build:css` بازتولید می‌شود؛ در غیر این صورت فقط تست به‌عنوان قفل رگرسیون باقی می‌ماند.
- **بررسی بصری:** پیش‌نمایش زنده با هر ۱۰ ترکیب روی داشبورد/لیست مشتریان/فرم فاکتور (در صورت امکان محیط) و چک‌لیست دستی RTL در گزارش تسک ثبت می‌شود.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] تست کنتراست هر ۱۰ ترکیب را با نسبت واقعی (و حداقل نسبت هر تم) پاس کند.
- [ ] ممیزی RTL/ریسپانسیو/چاپ مستند شود و هیچ CDN خارجی در دارایی‌ها نباشد.
- [ ] در صورت تغییر CSS، خروجی کامپایل‌شدهٔ `assets/css/app.css` نیز در کامیت باشد.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `tests/Unit/ThemeContrastTest.php (new, 3 tests / 362 asserts)`
- **Test Results:**
  - P3-T04 subscriber: 3/3 passed (362 asserts). All 11 text pairings x 10 combos >= 4.5 WCAG AA; no CSS change required.
- **Contrast Table (10 combos):**
  - Minimum across all pairings: 5.02 (saffron light, primary-fg on primary / accent on surface).
  - pistachio light 5.48, dark 5.85 | saffron light 5.02, dark 8.33 | turquoise light 5.36, dark 8.96 | slate light 8.72, dark 6.70 | charcoal light 17.72, dark 18.10 (primary-fg on primary).
  - RTL layouts (app/auth/install/print), viewport meta, print 80mm/58mm contract, and the reviewed physical-utility baseline (<=8) are locked by test.
