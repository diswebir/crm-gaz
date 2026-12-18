<?php
use App\Services\CustomerService;

$perms = (array) ($currentPermissions ?? []);
$canCreate = in_array('customers.create', $perms, true);
$canDelete = in_array('customers.delete', $perms, true);
?>
<div class="space-y-5" x-data="{
  selected: [],
  allIds: <?= e(json_encode(array_map(static fn(array $c): int => (int) $c['id'], $result['items']))) ?>,
  toggleAll(checked) {
    this.selected = checked ? [...this.allIds] : [];
  }
}">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">مدیریت مشتریان</h1>
      <p class="text-xs text-ink-muted mt-1 num">مجموع <?= e(fa($result['total'])) ?> مشتری</p>
    </div>
    <?php if ($canCreate): ?>
      <a href="<?= e(url('/customers/create')) ?>" class="btn-primary self-start sm:self-auto">
        <?= icon('user-plus', 'w-4 h-4') ?>
        <span>ثبت مشتری جدید</span>
      </a>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="get" action="<?= e(url('/customers')) ?>" class="card card-body py-3.5">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-<?= $canViewAll ? '6' : '5' ?> gap-3">
      <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="جستجو نام، شرکت، موبایل، کد ملی..." class="input lg:col-span-2">
      <select name="channel" class="select">
        <option value="">همه کانال‌ها</option>
        <?php foreach ($channels as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['channel'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="customer_type" class="select">
        <option value="">همه انواع مشتری</option>
        <?php foreach ($types as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['customer_type'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($canViewAll): ?>
        <select name="assigned_to" class="select">
          <option value="">همه کارشناسان</option>
          <?php foreach ($staffList as $s): ?>
            <option value="<?= e((string) $s['id']) ?>" <?= (string) $filters['assigned_to'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <button type="submit" class="btn-secondary">فیلتر</button>
    </div>
  </form>

  <!-- Bulk transfer bar (admin/manager only) -->
  <?php if ($canTransfer && !empty($staffList)): ?>
    <div x-show="selected.length > 0" x-cloak class="rounded-xl border border-primary/40 bg-primary-soft/60 px-4 py-3">
      <form method="post" action="<?= e(url('/customers/transfer')) ?>" class="flex flex-wrap items-center gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="/customers">
        <template x-for="id in selected" :key="id">
          <input type="hidden" name="customer_ids[]" :value="id">
        </template>
        <span class="text-xs font-semibold text-ink num"><span x-text="selected.length"></span> مشتری انتخاب شده</span>
        <select name="target_user_id" required class="select w-52 text-xs py-1.5">
          <option value="">انتخاب کارشناس مقصد...</option>
          <?php foreach ($staffList as $s): ?>
            <option value="<?= e((string) $s['id']) ?>"><?= e($s['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="reason" placeholder="دلیل انتقال (اختیاری)" class="input w-48 text-xs py-1.5">
        <button type="submit" class="btn-primary text-xs py-1.5 px-3">
          <?= icon('swap', 'w-3.5 h-3.5') ?>
          <span>انتقال گروهی</span>
        </button>
      </form>
    </div>
  <?php endif; ?>

  <!-- Table -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <?php if ($canTransfer): ?>
              <th class="w-10">
                <input type="checkbox" @change="toggleAll($event.target.checked)" :checked="allIds.length > 0 && selected.length === allIds.length" aria-label="انتخاب همه">
              </th>
            <?php endif; ?>
            <th>نام مشتری / شرکت</th>
            <th>نوع</th>
            <th>کانال</th>
            <th>شماره تماس</th>
            <th>شهر</th>
            <?php if ($canViewAll): ?>
              <th>کارشناس مسئول</th>
            <?php endif; ?>
            <th>تاریخ ثبت</th>
            <th class="text-left">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($result['items'])): ?>
            <tr>
              <td colspan="<?= ($canTransfer ? 1 : 0) + ($canViewAll ? 1 : 0) + 7 ?>" class="text-center py-10 text-sm text-ink-muted">
                هیچ مشتری با این فیلتر یافت نشد.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($result['items'] as $c): ?>
              <?php $cid = (int) $c['id']; ?>
              <tr>
                <?php if ($canTransfer): ?>
                  <td>
                    <input type="checkbox" :value="<?= $cid ?>" x-model.number="selected" aria-label="انتخاب مشتری">
                  </td>
                <?php endif; ?>
                <td>
                  <a href="<?= e(url('/customers/' . $cid)) ?>" class="font-semibold text-ink hover:text-primary transition-colors">
                    <?= e($c['full_name']) ?>
                  </a>
                  <?php if (!empty($c['company_name'])): ?>
                    <div class="text-xs text-ink-muted mt-0.5"><?= e($c['company_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="<?= $c['customer_type'] === 'organization' ? 'badge-primary' : 'badge-neutral' ?>">
                    <?= e(CustomerService::typeLabel((string) $c['customer_type'])) ?>
                  </span>
                </td>
                <td class="text-xs text-ink-muted"><?= e(CustomerService::channelLabel((string) $c['channel'])) ?></td>
                <td dir="ltr" class="num text-xs font-medium text-ink"><?= e(fa($c['phone'])) ?></td>
                <td class="text-xs text-ink-muted"><?= e($c['city'] ?: ($c['province'] ?: '—')) ?></td>
                <?php if ($canViewAll): ?>
                  <td class="text-xs text-ink-muted"><?= e($c['assignee_name'] ?? '—') ?></td>
                <?php endif; ?>
                <td class="num text-xs text-ink-muted"><?= e(jdate($c['created_at'], 'Y/m/d')) ?></td>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <a href="<?= e(url('/customers/' . $cid)) ?>" class="btn-ghost px-2 py-1 text-xs">پروفایل</a>
                    <a href="<?= e(url('/customers/' . $cid . '/edit')) ?>" class="btn-ghost px-2 py-1 text-xs">ویرایش</a>
                    <?php if ($canDelete): ?>
                      <form method="post" action="<?= e(url('/customers/' . $cid . '/delete')) ?>" class="inline" onsubmit="return confirm('آیا از حذف نرم این مشتری مطمئن هستید؟');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-ghost px-2 py-1 text-xs text-rose-600 dark:text-rose-400">حذف</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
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
        'base_url' => url('/customers'),
        'query' => array_filter($filters, static fn($v): bool => $v !== ''),
    ];
    require __DIR__ . '/../partials/pagination.php';
    ?>
  </div>
</div>
