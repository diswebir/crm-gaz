<?php
use App\Services\CustomerService;

$perms = (array) ($currentPermissions ?? []);
$canCreate = in_array('customers.create', $perms, true);
$canDelete = in_array('customers.delete', $perms, true);
?>
<div class="space-y-5" x-data="{
  selected: [],
  exportOpen: false,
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
    <div class="flex items-center gap-2 self-start sm:self-auto">
      <?php if (!empty($canExport)): ?>
        <button type="button" @click="exportOpen = true" class="btn-secondary text-xs">
          <?= icon('download', 'w-4 h-4') ?>
          <span>خروجی Excel / PDF</span>
        </button>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <a href="<?= e(url('/customers/create')) ?>" class="btn-primary text-xs">
          <?= icon('user-plus', 'w-4 h-4') ?>
          <span>ثبت مشتری جدید</span>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Filters -->
  <?php
  $hasAdv = ($filters['city'] !== '' || $filters['tag_id'] !== '' || $filters['loyalty_tier_id'] !== '' || $filters['from'] !== '' || $filters['to'] !== '' || $filters['inactive_days'] !== '');
  ?>
  <form method="get" action="<?= e(url('/customers')) ?>" class="card card-body py-3.5 space-y-3" x-data="{ adv: <?= $hasAdv ? 'true' : 'false' ?> }">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-<?= $canViewAll ? '7' : '6' ?> gap-3">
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
      <button type="button" @click="adv = !adv" class="btn-ghost border border-line text-xs justify-center">
        <?= icon('filter', 'w-3.5 h-3.5') ?>
        <span>پیشرفته</span>
      </button>
      <button type="submit" class="btn-secondary">فیلتر</button>
    </div>

    <div x-show="adv" x-cloak class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 pt-3 border-t border-line">
      <input type="text" name="city" value="<?= e($filters['city']) ?>" placeholder="شهر (مثلاً اصفهان)" class="input text-xs">
      <select name="tag_id" class="select text-xs">
        <option value="">همه برچسب‌ها</option>
        <?php foreach (($allTags ?? []) as $t): ?>
          <option value="<?= e((string) $t['id']) ?>" <?= (string) $filters['tag_id'] === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['name_fa']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="loyalty_tier_id" class="select text-xs">
        <option value="">همه سطوح وفاداری</option>
        <option value="none" <?= $filters['loyalty_tier_id'] === 'none' ? 'selected' : '' ?>>بدون سطح</option>
        <?php foreach (($allTiers ?? []) as $lt): ?>
          <option value="<?= e((string) $lt['id']) ?>" <?= (string) $filters['loyalty_tier_id'] === (string) $lt['id'] ? 'selected' : '' ?>><?= e($lt['name_fa']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="from" dir="ltr" value="<?= e($filters['from']) ?>" placeholder="ثبت از 1405/01/01" class="input text-xs num">
      <input type="text" name="to" dir="ltr" value="<?= e($filters['to']) ?>" placeholder="ثبت تا 1405/12/29" class="input text-xs num">
      <select name="inactive_days" class="select text-xs">
        <option value="">وضعیت خرید (همه)</option>
        <option value="30" <?= $filters['inactive_days'] === '30' ? 'selected' : '' ?>>بدون خرید در ۳۰ روز اخیر</option>
        <option value="60" <?= $filters['inactive_days'] === '60' ? 'selected' : '' ?>>بدون خرید در ۶۰ روز اخیر</option>
        <option value="90" <?= $filters['inactive_days'] === '90' ? 'selected' : '' ?>>بدون خرید در ۹۰ روز اخیر</option>
        <option value="180" <?= $filters['inactive_days'] === '180' ? 'selected' : '' ?>>بدون خرید در ۶ ماه اخیر</option>
      </select>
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
                  <div class="flex items-center gap-1.5 flex-wrap">
                    <a href="<?= e(url('/customers/' . $cid)) ?>" class="font-semibold text-ink hover:text-primary transition-colors">
                      <?= e($c['full_name']) ?>
                    </a>
                    <?php if (!empty($c['loyalty_tier_name'])): ?>
                      <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold text-white" style="background-color: <?= e($c['loyalty_tier_color'] ?: '#64748b') ?>"><?= e($c['loyalty_tier_name']) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($c['company_name'])): ?>
                    <div class="text-xs text-ink-muted mt-0.5"><?= e($c['company_name']) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($customerTagsMap[$cid])): ?>
                    <div class="flex items-center gap-1 flex-wrap mt-1">
                      <?php foreach ($customerTagsMap[$cid] as $tg): ?>
                        <span class="inline-flex items-center rounded-md border px-1.5 py-0 text-[10px] text-ink-muted" style="border-color: <?= e($tg['color_hex'] ?: '#94a3b8') ?>"><?= e($tg['name_fa']) ?></span>
                      <?php endforeach; ?>
                    </div>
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

  <?php if (!empty($canExport)): ?>
    <!-- Export modal (FR-12) -->
    <div x-show="exportOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="exportOpen = false">
      <div class="card w-full max-w-lg" @click.outside="exportOpen = false">
        <div class="card-header flex items-center justify-between">
          <h3 class="font-bold text-sm text-ink flex items-center gap-2"><?= icon('download', 'w-4 h-4') ?> خروجی گرفتن از مشتریان</h3>
          <button type="button" @click="exportOpen = false" class="btn-ghost p-1"><?= icon('x', 'w-4 h-4') ?></button>
        </div>
        <form method="post" action="<?= e(url('/customers/export')) ?>" class="card-body space-y-4 text-xs">
          <?= csrf_field() ?>
          <?php foreach ($filters as $fk => $fv): ?>
            <input type="hidden" name="<?= e($fk) ?>" value="<?= e((string) $fv) ?>">
          <?php endforeach; ?>
          <template x-for="id in selected" :key="'exp-' + id">
            <input type="hidden" name="customer_ids[]" :value="id">
          </template>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="label">فرمت فایل</label>
              <select name="format" class="select text-xs">
                <option value="xlsx">اکسل (.xlsx) — RTL</option>
                <option value="csv">CSV (UTF-8 BOM)</option>
                <option value="pdf">PDF چاپی فارسی (A4)</option>
              </select>
            </div>
            <div>
              <label class="label">محدوده رکوردها</label>
              <select name="scope" class="select text-xs">
                <option value="filtered">تمام نتایج فیلتر فعلی (<?= e(fa($result['total'])) ?>)</option>
                <template x-if="selected.length > 0">
                  <option value="selected" x-text="'فقط ردیف‌های انتخاب‌شده (' + selected.length + ')'"></option>
                </template>
              </select>
            </div>
          </div>

          <div>
            <label class="label mb-1.5">انتخاب ستون‌ها</label>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 max-h-44 overflow-y-auto rounded-xl border border-line p-2.5">
              <?php foreach (\App\Services\CustomerExportService::COLUMNS as $ck => $cl): ?>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                  <input type="checkbox" name="columns[]" value="<?= e($ck) ?>" <?= in_array($ck, \App\Services\CustomerExportService::DEFAULT_COLUMNS, true) ? 'checked' : '' ?>>
                  <span><?= e($cl) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-2 border-t border-line">
            <button type="button" @click="exportOpen = false" class="btn-secondary">انصراف</button>
            <button type="submit" class="btn-primary">دانلود فایل</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>
