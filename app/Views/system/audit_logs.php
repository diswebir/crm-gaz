<div class="space-y-5">
  <div>
    <h1 class="text-xl font-bold text-ink">گزارش ممیزی و رویدادها (Audit Log)</h1>
    <p class="text-xs text-ink-muted mt-1 num">ثبت تغییرناپذیر عملیات حساس سیستم — مجموع <?= e(fa($result['total'])) ?> رویداد</p>
  </div>

  <form method="get" action="<?= e(url('/system/audit-logs')) ?>" class="card card-body py-3.5">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      <input name="q" value="<?= e($filters['q']) ?>" placeholder="جستجو کاربر، عملیات، IP..." class="input text-xs lg:col-span-2">
      <input name="action" dir="ltr" value="<?= e($filters['action']) ?>" placeholder="عملیات (مثلاً invoice.)" class="input text-xs font-mono">
      <select name="actor_user_id" class="select text-xs">
        <option value="">همه کاربران</option>
        <?php foreach ($staffList as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= (string) $filters['actor_user_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn-secondary text-xs">فیلتر</button>
    </div>
  </form>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table text-xs">
        <thead><tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>موجودیت</th><th>IP</th><th>جزئیات</th></tr></thead>
        <tbody>
          <?php if (empty($result['items'])): ?>
            <tr><td colspan="6" class="text-center py-8 text-ink-muted">رویدادی یافت نشد.</td></tr>
          <?php else: ?>
            <?php foreach ($result['items'] as $row): ?>
              <tr>
                <td class="num text-ink-muted whitespace-nowrap"><?= e(jdate($row['created_at'], 'Y/m/d H:i:s')) ?></td>
                <td class="font-semibold"><?= e($row['actor_name_snapshot'] ?: 'سیستم') ?></td>
                <td dir="ltr" class="font-mono text-primary"><?= e($row['action']) ?></td>
                <td dir="ltr" class="font-mono text-ink-muted"><?= e($row['entity_type']) ?><?= !empty($row['entity_id']) ? '#' . (int) $row['entity_id'] : '' ?></td>
                <td dir="ltr" class="font-mono text-ink-muted"><?= e($row['ip_address'] ?: '—') ?></td>
                <td dir="ltr" class="font-mono text-[10px] text-ink-muted max-w-xs truncate"><?= e($row['new_values'] ?: $row['old_values'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
    $pagination = [
        'page' => $result['page'],
        'last_page' => $result['last_page'],
        'total' => $result['total'],
        'base_url' => url('/system/audit-logs'),
        'query' => array_filter($filters, static fn($v): bool => $v !== ''),
    ];
    require __DIR__ . '/../partials/pagination.php';
    ?>
  </div>
</div>
