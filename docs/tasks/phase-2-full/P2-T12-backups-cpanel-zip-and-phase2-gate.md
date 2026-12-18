---
id: P2-T12
phase: phase-2-full
title: Pure-PHP Backup/Restore, cPanel ZIP Packager, Theme Polish & Phase 2 Gate
status: DONE
depends_on: [P2-T02, P2-T03, P2-T04, P2-T05, P2-T06, P2-T07, P2-T08, P2-T09, P2-T10, P2-T11]
requirements: [ENH-06, FR-15, FR-18]
---

# P2-T12 — پشتیبان‌گیری PHP خالص، بسته‌بندی cPanel ZIP، پولیش تم و گیت فاز ۲

## 🎯 هدف (Goal)
پیاده‌سازی پشتیبان‌گیری و بازیابی دیتابیس با **PHP خالص** (بدون `mysqldump`)، ساخت اسکریپت تولید بسته ZIP آماده آپلود روی cPanel، پولیش نهایی ۱۰ ترکیب تم (۵ پالت × روشن/تیره)، به‌روزرسانی مستندات و اجرای گیت خروجی فاز ۲.

## 🔧 مشخصات فنی (Technical Spec)
- **Backup (`app/Services/BackupService.php` & `BackupController.php`):**
  - Pure-PHP SQL exporter supporting MySQL/MariaDB (`SHOW TABLES`, `SHOW CREATE TABLE`, batched `INSERT INTO`) and SQLite (`sqlite_master`), writing `backup-YYYYMMDD-HHMMSS-<hex>.sql` (or `.sql.gz` if requested and `zlib` enabled) into `storage/backups/`.
  - Routes (all gated by `backups.manage`): `GET /backups`, `POST /backups/create`, `GET /backups/{filename}/download` (strict regex + `realpath` + `$session->release()`), `POST /backups/{filename}/delete`, `POST /backups/{filename}/restore` (requires explicit typed confirmation `RESTORE` and logs `backup.restored`).
- **cPanel Packager (`cli/build-cpanel-zip.php`):** Builds a clean `crm-gaz-cpanel.zip` using PHP `ZipArchive` (excluding `.git`, `node_modules`, `tests`, `resources`, `docs/tasks`, `storage/config/app.php`, `storage/config/installed.lock`, runtime logs/cache/backups).
- **Theme Polish (`resources/css/input.css`, `app/Core/Themes.php`):** Verify contrast & variables for all 5 palettes × 2 modes (including charts, badges, modal overlays, print bar).
- **Docs & Gate:** Update `README.md`, `docs/02_STATUS.md`, `docs/03_ROADMAP.md`, rebuild CSS, run full `php -l` + `tests/run.php` + strict render check + live preview check. Do NOT create Phase 3 task files until user approval!

## ✅ معیارهای پذیرش (Acceptance Criteria)
- [ ] پشتیبان‌گیری و بازیابی خالص PHP (بدون `mysqldump`) روی دیتابیس تست کار کند و دانلود/حذف در برابر Path Traversal ایمن باشد.
- [ ] اسکریپت `cli/build-cpanel-zip.php` بسته ZIP تمیز و بدون فایل‌های توسعه/حساس بسازد.
- [ ] تمام تست‌های فاز ۱ و ۲ صددرصد پاس شوند و هیچ `TODO`/`FIXME` یا CDN خارجی وجود نداشته باشد.
- [ ] `docs/02_STATUS.md` و `docs/03_ROADMAP.md` به‌روزرسانی و گیت فاز ۲ برای تأیید کاربر آماده شود.

## 📝 گزارش اجرا (Execution Log)
- **Files Created/Modified:**
- **Test Results:**
