---
id: P2-T03
phase: phase-2-full
title: Product Batches, Expiry Dates & Near-Expiry Alerts
status: DONE
depends_on: [P2-T01]
requirements: [ENH-01]
---

# P2-T03 — مدیریت بچ/لات، تاریخ انقضا و هشدار نزدیک انقضا

## 🎯 هدف (Goal)
ردیابی سری‌های تولید (بچ/لات) و تاریخ تولید/انقضای شمسی برای هر محصول گز و نمایش هشدارهای کالاهای منقضی‌شده یا نزدیک انقضا (مثلاً ۳۰ روز آینده).

## 🔧 مشخصات فنی (Technical Spec)
- **Repository:** `app/Repositories/ProductBatchRepository.php` (`forProduct`, `findById`, `create`, `update`, `softDelete`, `listExpiring(int $days)`).
- **Service:** `app/Services/ProductBatchService.php` — Jalali date parsing via `Jalali::fromJalali()`, ensures `expiry_date >= produced_date`, optional atomic sync with `InventoryService::adjustStock()` when receiving a new batch or writing off expired stock, logs `product.batch_*`.
- **Controller & Routes:**
  - `GET /products/expiring` (`products.view`)
  - `POST /products/{id}/batches` (`products.manage`)
  - `POST /products/{id}/batches/{batchId}/adjust` (`products.manage`)
  - `POST /products/{id}/batches/{batchId}/delete` (`products.manage`)
- **Views:** Section in `app/Views/products/show.php` + `app/Views/products/expiring.php` + link in `products/index.php`.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] ثبت بچ با تاریخ تولید/انقضای شمسی، تعداد اولیه و باقی‌مانده و امکان افزایش موجودی انبار به‌صورت اتمیک.
- [ ] صفحه `/products/expiring` بچ‌های منقضی و نزدیک انقضا (۱۵/۳۰/۶۰ روزه) را با نشان رنگی نمایش دهد.
- [ ] ثبت تاریخ انقضا قبل از تاریخ تولید با خطای فارسی رد شود.
- [ ] تست‌های یکپارچگی و RBAC پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
