---
id: P2-T05
phase: phase-2-full
title: Customer Loyalty Tiers & Gamification
status: DONE
depends_on: [P2-T01]
requirements: [FR-06]
---

# P2-T05 — لول‌بندی مشتریان و گیمیفیکیشن

## 🎯 هدف (Goal)
تعریف و مدیریت سطوح وفاداری مشتریان (برنزی، نقره‌ای، طلایی، الماس و سطوح دلخواه) با شرط حداقل مبلغ خرید و تعداد فاکتور، درصد تخفیف سطحی، محاسبه خودکار هنگام قطعی‌سازی/ابطال فاکتور و نمایش نشان و نوار پیشرفت در پروفایل ۳۶۰ درجه.

## 🔧 مشخصات فنی (Technical Spec)
- **Repository:** `app/Repositories/LoyaltyTierRepository.php` (`listAll`, `listActive`, `findById`, `create`, `update`, `delete`).
- **Service:** `app/Services/LoyaltyService.php` — `resolveTierForMetrics(int $totalSpend, int $orderCount, array $tiers)`, `recalculateCustomer(int $customerId)`, `recalculateAll()`, `progressForCustomer(int $customerId, int $totalSpend, int $orderCount)`.
- **Hooks:** Call `LoyaltyService::recalculateCustomer()` after `InvoiceService::create()` (finalized), `finalizeProforma()`, and `cancel()`.
- **Controller & Routes:** `LoyaltyTierController` under `/loyalty-tiers` (`settings.manage` or `customers.edit_all` — let's gate with `settings.manage` for edits/recalculate) + sidebar link.
- **Views:** `app/Views/loyalty/index.php` + badge & progress bar in `app/Views/customers/show.php` and `customers/index.php`.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مدیر بتواند سطوح وفاداری را اضافه/ویرایش/حذف و کل مشتریان را بازمحاسبه کند.
- [ ] قطعی‌سازی و ابطال فاکتور سطح مشتری را به‌صورت خودکار به‌روزرسانی کند (ابطال فاکتور باعث تنزل سطح در صورت افت از آستانه می‌شود).
- [ ] نوار پیشرفت تا سطح بعدی در پروفایل ۳۶۰ درجه به‌درستی نمایش داده شود.
- [ ] تست‌های محاسبه سطح و هوک فاکتور پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
