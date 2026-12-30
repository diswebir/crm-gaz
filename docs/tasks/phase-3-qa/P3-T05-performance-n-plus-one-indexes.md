---
id: P3-T05
phase: phase-3-qa
title: Performance Audit (Query Profiling, N+1 Elimination, Index Verification)
status: DONE
depends_on: [P2-T12]
requirements: [NFR-PERF]
---

# P3-T05 — ممیزی عملکرد، حذف N+1 و صحت ایندکس‌ها

## 🎯 هدف (Goal)
آماده‌سازی سیستم برای مقیاس مصوب (۱۰۰ کاربر همزمان، هزاران مشتری/فاکتور): پروفایل کوئری‌های مسیرهای داغ، حذف الگوهای N+1 یافت‌شده و تأیید اینکه هر فیلتر/مرتب‌سازی پرتکرار ایندکس متناسب دارد.

## 🔧 مشخصات فنی (Technical Spec)
- **Query counter:** افزودن شمارندهٔ سبک کوئری به `App\Core\Database` (`queryCount()`/`resetQueryCount()`) روی پایین‌ترین سطح اجرا (`query()`) تا تست عملکرد بتواند تعداد کوئری را قطعی بسنجد (بدون وابستگی به Timing).
- **N+1 hunt:** اسکن حلقه‌های `foreach` دارای کوئری در `app/`؛ مسیر شناخته‌شدهٔ مشکوک: `LoyaltyService::recalculateAll()` که به‌ازای هر مشتری سه کوئری (تجمیع + `listActive()` تکراری + آپدیت) اجرا می‌کند.
  - *بهینه‌سازی:* بارگذاری یک‌بارهٔ سطوح فعال، یک کوئری تجمیعی `GROUP BY customer_id` (با `LEFT JOIN` برای صفرخریدها)، محاسبهٔ سطح در PHP و آپدیت فقط ردیف‌های تغییریافته — با حفظ دقیق معنای فعلی (بالاترین `priority` منطبق).
- **Index audit:** تطبیق ایندکس‌های مایگریشن‌های `0001`–`0007` با فیلترهای واقعی (اسکوپ فروشنده، `issued_at`، `assigned_to`+`status`+`due_at` فالوآپ‌ها، `status`+`due_date` اقساط/چک‌ها، `target_*` اعلانات، `(status, queue, available_at)` صف جاب). در صورت یافتن خلأ واقعی، مایگریشن `0008` افزوده می‌شود (سازگار MySQL + مترجم SQLite تست).
- **Test file:** `tests/Integration/Phase3PerformanceTest.php`:
  - ‏`recalculateAll` روی حداقل ۴۰ مشتری با دادهٔ متنوع → درستی سطح هر مشتری + تعداد کوئری محدود (مثلاً `< 20` فارغ از تعداد مشتری).
  - شناسایی ایندکس‌های کلیدی در فایل‌های مایگریشن (Parse متن SQL).

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] ‏`recalculateAll` بدون N+1 و با رفتار یکسان (تست‌های فاز ۲ وفاداری همچنان سبز) اجرا شود.
- [ ] تست عملکرد قطعی (Query Count) در سوئیت ثبت شود؛ هیچ تست مبتنی بر زمان‌بندی شکننده اضافه نشود.
- [ ] نتیجهٔ ممیزی ایندکس‌ها مستند شود و مایگریشن اضافی فقط در صورت خلأ واقعی ساخته شود.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
  - `app/Core/Database.php (queryCount()/resetQueryCount() instrumentation)`
  - `app/Services/LoyaltyService.php (resolveTierId() shared; recalculateAll batched: 1 tier load + 1 grouped aggregate + 1 UPDATE per tier group in one transaction)`
  - `tests/Integration/Phase3PerformanceTest.php (new, 3 tests / 32 asserts)`
- **Test Results:**
  - P3-T05 subscriber: 3/3 passed (32 asserts). recalculateAll on 40 customers: <=15 queries (was ~120+), tier distribution exact (10 null/bronze/silver/gold), idempotent second run <=8 queries. Customer list page and dashboard query counts bounded; all hot-path indexes present in migrations (no 0008 needed).
- **Query Counts (before/after):**
