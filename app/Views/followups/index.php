<?php
$nowUtc = gmdate('Y-m-d H:i:s');
$tabs = ['pending' => 'در انتظار', 'overdue' => 'معوق / گذشته', 'done' => 'انجام‌شده', 'all' => 'همه'];
?>
<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">پیگیری‌ها و برچسب‌های مشتریان</h1>
      <p class="text-xs text-ink-muted mt-1">یادآورهای تماس، جلسات و برچسب‌گذاری فصلی (نوروز، یلدا، هدایای سازمانی)</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <?php foreach ($tabs as $k => $lbl): ?>
        <a href="<?= e(url('/followups?status=' . $k)) ?>" class="<?= $status === $k ? 'btn-primary' : 'btn-secondary' ?> text-xs py-1.5 px-3"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 card overflow-hidden">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">فهرست پیگیری‌ها (<?= e($tabs[$status]) ?>)</h2></div>
      <div class="overflow-x-auto">
        <table class="data-table text-xs">
          <thead>
            <tr><th>مشتری</th><th>موضوع / نوع</th><th>سررسید</th><th>وضعیت</th><th class="text-left">عملیات</th></tr>
          </thead>
          <tbody>
            <?php if (empty($items)): ?>
              <tr><td colspan="5" class="text-center py-8 text-ink-muted">پیگیری‌ای در این بخش ثبت نشده است.</td></tr>
            <?php else: ?>
              <?php foreach ($items as $f): ?>
                <?php $overdue = $f['status'] === 'pending' && $f['due_at'] < $nowUtc; ?>
                <tr>
                  <td>
                    <a href="<?= e(url('/customers/' . (int) $f['customer_id'])) ?>" class="font-semibold text-ink hover:text-primary"><?= e($f['customer_name']) ?></a>
                    <div class="text-[11px] text-ink-muted num" dir="ltr"><?= e(fa($f['customer_phone'])) ?></div>
                  </td>
                  <td>
                    <div class="font-semibold text-ink"><?= e($f['title']) ?></div>
                    <div class="text-[11px] text-ink-muted"><?= e($types[$f['followup_type']] ?? $f['followup_type']) ?> · <?= e($f['assignee_name'] ?? '—') ?></div>
                  </td>
                  <td class="num <?= $overdue ? 'text-rose-600 font-bold' : 'text-ink-muted' ?>"><?= e(jdate($f['due_at'], 'Y/m/d H:i')) ?></td>
                  <td>
                    <?php if ($f['status'] === 'done'): ?>
                      <span class="badge-success">انجام‌شده</span>
                    <?php elseif ($overdue): ?>
                      <span class="badge-danger">معوق</span>
                    <?php else: ?>
                      <span class="badge-warning">در انتظار</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-left">
                    <div class="flex items-center justify-end gap-1">
                      <?php if ($f['status'] === 'pending'): ?>
                        <form method="post" action="<?= e(url('/followups/' . (int) $f['id'] . '/complete')) ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="return_to" value="/followups?status=<?= e($status) ?>">
                          <button type="submit" class="btn-secondary py-1 px-2 text-[11px]">انجام شد</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="<?= e(url('/followups/' . (int) $f['id'] . '/delete')) ?>" onsubmit="return confirm('حذف این پیگیری؟');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="/followups?status=<?= e($status) ?>">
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

    <!-- Tags management -->
    <div class="card card-body space-y-4">
      <h2 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('tag', 'w-4 h-4') ?> برچسب‌های فصلی و دسته‌بندی</h2>
      <div class="flex flex-wrap gap-2">
        <?php foreach ($allTags as $t): ?>
          <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs" style="border-color: <?= e($t['color_hex']) ?>">
            <span class="w-2 h-2 rounded-full" style="background: <?= e($t['color_hex']) ?>"></span>
            <span><?= e($t['name_fa']) ?></span>
            <?php if ($canManageTags): ?>
              <form method="post" action="<?= e(url('/tags/' . (int) $t['id'] . '/delete')) ?>" class="inline" onsubmit="return confirm('حذف این برچسب؟');">
                <?= csrf_field() ?>
                <button type="submit" class="text-ink-muted hover:text-rose-600">×</button>
              </form>
            <?php endif; ?>
          </span>
        <?php endforeach; ?>
      </div>
      <?php if ($canManageTags): ?>
        <form method="post" action="<?= e(url('/tags')) ?>" class="space-y-2.5 pt-3 border-t border-line text-xs">
          <?= csrf_field() ?>
          <div class="font-semibold text-ink">افزودن برچسب جدید</div>
          <input name="name_fa" required placeholder="نام برچسب (مثلاً: شب یلدا ۱۴۰۵)" class="input text-xs">
          <div class="flex items-center gap-2">
            <input name="slug" dir="ltr" placeholder="شناسه انگلیسی (اختیاری)" class="input text-xs font-mono flex-1">
            <input name="color_hex" type="color" value="#059669" class="input w-12 h-9 p-1">
          </div>
          <button type="submit" class="btn-secondary w-full text-xs">ثبت برچسب</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
