<div class="space-y-6 max-w-4xl">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">پشتیبان‌گیری و بازیابی پایگاه داده</h1>
      <p class="text-xs text-ink-muted mt-1">تهیه نسخه پشتیبان SQL خالص PHP (سازگار با هاست اشتراکی cPanel بدون نیاز به mysqldump یا SSH)</p>
    </div>
    <form method="post" action="<?= e(url('/system/backups')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn-primary text-xs"><?= icon('database', 'w-4 h-4') ?> ایجاد پشتیبان جدید</button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table text-xs">
        <thead><tr><th>نام فایل</th><th>تاریخ ایجاد</th><th>حجم</th><th class="text-left">عملیات</th></tr></thead>
        <tbody>
          <?php if (empty($backups)): ?>
            <tr><td colspan="4" class="text-center py-8 text-ink-muted">هنوز فایل پشتیبانی ایجاد نشده است.</td></tr>
          <?php else: ?>
            <?php foreach ($backups as $b): ?>
              <tr>
                <td dir="ltr" class="font-mono font-semibold text-ink"><?= e($b['filename']) ?></td>
                <td class="num text-ink-muted"><?= e(jdate(gmdate('Y-m-d H:i:s', $b['created_at']), 'Y/m/d H:i')) ?></td>
                <td class="num text-ink-muted"><?= e(fa(number_format($b['size'] / 1024, 1))) ?> KB</td>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <a href="<?= e(url('/system/backups/' . rawurlencode($b['filename']) . '/download')) ?>" class="btn-secondary py-1 px-2 text-[11px]">دانلود</a>
                    <form method="post" action="<?= e(url('/system/backups/' . rawurlencode($b['filename']) . '/restore')) ?>" onsubmit="return confirm('هشدار: تمام داده‌های فعلی با این فایل جایگزین می‌شوند. آیا مطمئن هستید؟');">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-secondary py-1 px-2 text-[11px] text-amber-600">بازیابی</button>
                    </form>
                    <form method="post" action="<?= e(url('/system/backups/' . rawurlencode($b['filename']) . '/delete')) ?>" onsubmit="return confirm('حذف این فایل پشتیبان؟');">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-ghost p-1 text-rose-600"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
