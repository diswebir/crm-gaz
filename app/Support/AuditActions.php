<?php
declare(strict_types=1);

namespace App\Support;

/** Canonical audit action keys → Persian labels. */
final class AuditActions
{
    public const MAP = [
        'auth.login'          => 'ورود به سیستم',
        'auth.logout'         => 'خروج از سیستم',
        'auth.locked'         => 'قفل شدن لاگین (تلاش ناموفق)',
        'staff.create'        => 'ایجاد کارکن جدید',
        'staff.edit'          => 'ویرایش کارکن',
        'staff.deactivate'    => 'غیرفعال‌سازی کارکن',
        'staff.activate'      => 'فعال‌سازی کارکن',
        'staff.delete'        => 'حذف کارکن',
        'staff.transfer'      => 'انتقال مشتری بین فروشندگان',
        'staff.reassign'      => 'تخصیص مجدد مشتریان (حذف امن)',
        'customer.create'     => 'ثبت مشتری جدید',
        'customer.edit'       => 'ویرایش مشتری',
        'customer.delete'     => 'حذف مشتری',
        'customer.duplicate_override' => 'ثبت مشتری با وجود تشابه',
        'product.create'      => 'ایجاد محصول',
        'product.edit'        => 'ویرایش محصول',
        'product.delete'      => 'حذف محصول',
        'stock.adjust'        => 'افزودن/اصلاح موجودی',
        'invoice.create'      => 'صدور فاکتور',
        'invoice.cancel'      => 'لغو فاکتور',
        'invoice.payment'     => 'ثبت/تغییر وضعیت پرداخت',
        'invoice.delivery'    => 'تغییر وضعیت تحویل',
        'settings.update'     => 'تغییر تنظیمات',
        'report.export'       => 'خروجی CSV گزارش فروش',
        'backup.download'     => 'دانلود بکاپ دیتابیس',
        'setup.completed'     => 'تکمیل ویزارد نصب',
        'customers.export'    => 'خروجی اکسل/PDF لیست مشتریان',
        'invoice.credit_override' => 'صدور فاکتور با عبور از سقف اعتبار (تأیید مدیر)',
        'installment_plan.create' => 'ثبت طرح اقساطی',
        'installment.status'  => 'تغییر وضعیت قسط',
        'check.create'        => 'ثبت چک صیادی',
        'check.status'        => 'تغییر وضعیت چک',
        'bot.job_failed'      => 'ناموفق ماندن ارسال پیام ربات',
        'bot.enqueue_failed'  => 'خطا در افزودن به صف پیام ربات',
        'announcement.create' => 'انتشار اعلان داخلی',
        'announcement.delete' => 'حذف اعلان داخلی',
    ];

    public static function label(string $action): string
    {
        return self::MAP[$action] ?? $action;
    }
}
