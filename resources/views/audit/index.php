<?php
/** @var array $rows */
/** @var array $users */
/** @var array $filters */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var array $actions */
use App\Support\AuditActions;
?>
<div class="page-head">
  <h1>لاگ ممیزی <span class="muted small">(<?= fa_digits($total) ?> ردیف)</span></h1>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(url('/audit/export?' . http_build_query(array_filter($filters)))) ?>">دانلود CSV</a>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/audit')) ?>">
  <label class="field"><span>از تاریخ <span class="muted small">(جلالی)</span></span>
    <input class="input" type="text" name="date_from" value="<?= e($filters['date_from']) ?>" dir="ltr" style="text-align:left" placeholder="1404/01/01" inputmode="numeric">
  </label>
  <label class="field"><span>تا تاریخ</span>
    <input class="input" type="text" name="date_to" value="<?= e($filters['date_to']) ?>" dir="ltr" style="text-align:left" placeholder="1404/12/29" inputmode="numeric">
  </label>
  <label class="field"><span>کاربر</span>
    <select class="input" name="user_id">
      <option value="">همه</option>
      <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= (string)$filters['user_id'] === (string)$u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label class="field"><span>عملیات</span>
    <select class="input" name="action">
      <option value="">همه</option>
      <option value="invoice.*" <?= $filters['action'] === 'invoice.*' ? 'selected' : '' ?>>همهٔ فاکتورها (invoice.*)</option>
      <option value="customer.*" <?= $filters['action'] === 'customer.*' ? 'selected' : '' ?>>همهٔ مشتریان (customer.*)</option>
      <option value="staff.*" <?= $filters['action'] === 'staff.*' ? 'selected' : '' ?>>همهٔ کارکنان (staff.*)</option>
      <?php foreach ($actions as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['action'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">فیلتر</button></div>
</form>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>موجودیت</th><th>جزئیات</th><th>IP</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="6">رویدادی با این فیلتر یافت نشد.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="muted nowrap"><?= e(fa_date($r['created_at'], 'datetime')) ?></td>
          <td><?= e($r['user_name'] ?? 'سیستم') ?></td>
          <td><?= e(AuditActions::label((string)$r['action'])) ?></td>
          <td class="muted" dir="ltr" style="text-align:right"><?= e($r['entity_type'] ?? '') ?> <?= e($r['entity_id'] ?? '') ?></td>
          <td class="muted small" style="max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" dir="ltr" title="<?= e((string)($r['meta'] ?? '')) ?>"><?= e((string)($r['meta'] ?? '')) ?></td>
          <td dir="ltr" class="muted small" style="text-align:right"><?= e($r['ip'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $query = $filters; require __DIR__ . '/../partials/pagination.php'; ?>
