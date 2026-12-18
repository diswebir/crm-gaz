---
id: P2-T06
phase: phase-2-full
title: B2B Organization Profiles, Seasonal Tags & Follow-ups / Call Logs
status: DONE
depends_on: [P2-T01]
requirements: [FR-13, ENH-04, ENH-08]
---

# P2-T06 — اطلاعات سازمانی تکمیلی، برچسب‌های فصلی و پیگیری/لاگ تماس

## 🎯 هدف (Goal)
تکمیل پرونده مشتریان سازمانی (شناسه ملی حقوقی، کد اقتصادی، شماره ثبت، سقف اعتبار، رابطین مجاز)، اختصاص برچسب‌های فصلی (نوروز، یلدا، هدایای سازمانی...) و ثبت لاگ تماس و پیگیری‌های زمان‌بندی‌شده (Follow-up) با یادآور در داشبورد.

## 🔧 مشخصات فنی (Technical Spec)
- **Repositories:** `OrganizationRepository` (`organization_profiles`, `organization_contacts`), `CustomerTagRepository` (`customer_tags`, `customer_tag_links`), `FollowupRepository` (`customer_followups`, mandatory `?int $assignedScope`).
- **Services:** `OrganizationService`, `FollowupService` (Jalali due date/time, types: `call`, `meeting`, `message`, `other`, status: `pending`, `done`, `cancelled`).
- **Routes:**
  - `POST /customers/{id}/organization` (update legal/credit profile)
  - `POST /customers/{id}/contacts` & `POST /customers/{id}/contacts/{contactId}/delete`
  - `POST /customers/{id}/tags` (sync tags) + `POST /tags` (manage tags)
  - `GET /followups`, `POST /customers/{id}/followups`, `POST /followups/{id}/complete`, `POST /followups/{id}/delete`
- **Views:** Tabs/sections inside `app/Views/customers/show.php` + `app/Views/followups/index.php` + sidebar link + upcoming follow-ups/reminders widget in dashboards.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] اطلاعات حقوقی، سقف اعتبار و رابطین مجاز برای مشتریان سازمانی قابل ثبت و ویرایش باشد (و برای حقیقی نمایش داده نشود).
- [ ] برچسب‌های فصلی قابل افزودن/حذف روی مشتری باشند و در لیست/فیلتر دیده شوند.
- [ ] ثبت و تکمیل پیگیری/لاگ تماس با تاریخ شمسی و ایزولاسیون کامل RBAC (فروشنده فقط پیگیری‌های خود را ببیند و تغییر دهد).
- [ ] تست‌های یکپارچگی و RBAC پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
