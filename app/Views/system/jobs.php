<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">صف کارهای پس‌زمینه (Queue)</h1>
      <p class="text-xs text-ink-muted mt-1">مدیریت و اجرای دستی یا زمان‌بندی‌شده کارهای غیرهمزمان</p>
    </div>
    <form method="post" action="<?= e(url('/system/jobs/run')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn-primary text-xs"><?= icon('refresh', 'w-4 h-4') ?> اجرای دستی صف (۲۵ مورد)</button>
    </form>
  </div>

  <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
    <div class="card card-body py-3"><div class="text-xs text-ink-muted">در انتظار</div><div class="text-lg font-bold text-amber-600 num"><?= e(fa($counts['pending'])) ?></div></div>
    <div class="card card-body py-3"><div class="text-xs text-ink-muted">در حال اجرا</div><div class="text-lg font-bold text-sky-600 num"><?= e(fa($counts['processing'])) ?></div></div>
    <div class="card card-body py-3"><div class="text-xs text-ink-muted">موفق</div><div class="text-lg font-bold text-emerald-600 num"><?= e(fa($counts['completed'])) ?></div></div>
    <div class="card card-body py-3"><div class="text-xs text-ink-muted">ناموفق</div><div class="text-lg font-bold text-rose-600 num"><?= e(fa($counts['failed'])) ?></div></div>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table text-xs">
        <thead><tr><th>#</th><th>نوع کار</th><th>وضعیت</th><th>تلاش</th><th>زمان ایجاد</th><th>آخرین خطا</th><th></th></tr></thead>
        <tbody>
          <?php if (empty($jobs)): ?>
            <tr><td colspan="7" class="text-center py-8 text-ink-muted">صف کارها خالی است.</td></tr>
          <?php else: ?>
            <?php foreach ($jobs as $j): ?>
              <tr>
                <td class="num"><?= e(fa((int) $j['id'])) ?></td>
                <td dir="ltr" class="font-mono"><?= e($j['job_type']) ?></td>
                <td>
                  <?php $cls = match ($j['status']) { 'completed' => 'badge-success', 'failed' => 'badge-danger', 'processing' => 'badge-info', default => 'badge-warning' }; ?>
                  <span class="<?= $cls ?>"><?= e($j['status']) ?></span>
                </td>
                <td class="num"><?= e(fa((int) $j['attempts'])) ?> / <?= e(fa((int) $j['max_attempts'])) ?></td>
                <td class="num text-ink-muted"><?= e(jdate($j['created_at'], 'Y/m/d H:i')) ?></td>
                <td class="text-rose-600 max-w-xs truncate"><?= e($j['last_error'] ?: '—') ?></td>
                <td class="text-left">
                  <?php if ($j['status'] === 'failed'): ?>
                    <form method="post" action="<?= e(url('/system/jobs/' . (int) $j['id'] . '/retry')) ?>">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">تلاش مجدد</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
