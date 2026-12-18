---
id: P2-T11
phase: phase-2-full
title: Internal Announcements (Read Receipts) & Audit Log Viewer
status: DONE
depends_on: [P2-T01]
requirements: [FR-19, ENH-05]
---

# P2-T11 — اعلانات داخلی مدیریت (با رسید خوانده‌شدن) و پنل گزارش ممیزی

## 🎯 هدف (Goal)
پیاده‌سازی سیستم اعلانات داخلی برای ارسال پیام توسط مدیریت به همه، یک نقش یا یک کاربر خاص (با اولویت، شمارنده خوانده‌نشده در نوار بالا و رسید خوانده‌شدن) و ساخت پنل مشاهده و فیلتر گزارش ممیزی (`audit_logs`).

## 🔧 مشخصات فنی (Technical Spec)
- **Announcements:** `AnnouncementRepository`, `AnnouncementService`, `AnnouncementController` (`GET /announcements`, `POST /announcements` [`announcements.manage`], `POST /announcements/{id}/read`, `POST /announcements/{id}/delete` [`announcements.manage`], `GET /api/v1/announcements/unread-count`). Target types: `all`, `role`, `user`; priorities: `normal`, `important`, `urgent`.
- **Topbar Badge:** Lightweight unread announcement indicator & quick link in `app/Views/partials/topbar.php`.
- **Audit Log Viewer:** `AuditLogController` (`GET /audit-logs` gated by `audit.view`) with filters (`q`, `action`, `entity_type`, `user_id`, `from`, `to` Jalali), pagination, and formatted JSON before/after diff view.

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] مدیر بتواند اعلان را به همه، یک نقش یا یک کاربر خاص بفرستد و کارشناس فقط اعلانات هدف‌گذاری‌شده برای خود را ببیند.
- [ ] ثبت رسید خوانده‌شدن (`announcement_reads`) idempotent باشد و آمار خوانده‌شدن برای مدیر نمایش داده شود.
- [ ] پنل گزارش ممیزی فقط با مجوز `audit.view` در دسترس باشد و امکان ویرایش/حذف رکوردهای `audit_logs` وجود نداشته باشد.
- [ ] تست‌های یکپارچگی و RBAC پاس شوند.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
