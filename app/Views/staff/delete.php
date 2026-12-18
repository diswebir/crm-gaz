<?php
$owned = (int) $ownedCount;
$initialAlloc = [];
foreach ($targets as $t) {
    $initialAlloc[(int) $t['id']] = 0;
}
?>
<div class="space-y-5 max-w-2xl" x-data="{
  total: <?= $owned ?>,
  mode: 'all',
  targetId: '<?= !empty($targets) ? (int) $targets[0]['id'] : '' ?>',
  alloc: <?= e(json_encode($initialAlloc)) ?>,
  ids: <?= e(json_encode(array_map(static fn(array $t): int => (int) $t['id'], $targets))) ?>,
  get sum() {
    return Object.values(this.alloc).reduce((a, b) => a + (parseInt(b, 10) || 0), 0);
  },
  get remaining() {
    return this.total - this.sum;
  },
  get canSubmit() {
    if (this.total === 0) return true;
    if (this.mode === 'all') return this.targetId !== '';
    return this.remaining === 0 && Object.values(this.alloc).every(v => (parseInt(v, 10) || 0) >= 0);
  },
  splitEvenly() {
    if (this.ids.length === 0) return;
    const base = Math.floor(this.total / this.ids.length);
    let rem = this.total % this.ids.length;
    this.ids.forEach(id => {
      this.alloc[id] = base + (rem > 0 ? 1 : 0);
      if (rem > 0) rem--;
    });
  }
}">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">حذف امن کارمند</h1>
      <p class="text-xs text-ink-muted mt-1"><?= e($member['full_name']) ?> (<?= e($member['role_name_fa']) ?>)</p>
    </div>
    <a href="<?= e(url('/staff')) ?>" class="btn-secondary">بازگشت</a>
  </div>

  <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/60 dark:text-amber-200 space-y-1">
    <div class="font-bold">حفظ کامل سوابق فروش (Soft Delete)</div>
    <p>حذف کارمند به‌صورت نرم انجام می‌شود و تمام فاکتورهای تاریخی همچنان به نام این کارمند (<?= e($member['full_name']) ?>) ثبت و در گزارش‌ها محفوظ می‌مانند.</p>
  </div>

  <form method="post" action="<?= e(url('/staff/' . (int) $member['id'] . '/delete')) ?>" class="card card-body space-y-5">
    <?= csrf_field() ?>

    <?php if ($owned === 0): ?>
      <p class="text-sm text-ink">این کارمند هیچ مشتری فعالی ندارد و می‌توانید با خیال راحت حساب او را حذف کنید.</p>
    <?php elseif (empty($targets)): ?>
      <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/60 dark:text-rose-200">
        این کارمند <strong class="num"><?= e(fa($owned)) ?></strong> مشتری فعال دارد، اما هیچ کارشناس فعال دیگری برای انتقال مشتریان وجود ندارد. ابتدا یک کارشناس جدید ایجاد یا فعال کنید.
      </div>
    <?php else: ?>
      <div class="text-sm text-ink">
        این کارمند <strong class="num text-primary"><?= e(fa($owned)) ?></strong> مشتری فعال دارد. پیش از حذف، روش انتقال همه مشتریان را مشخص کنید:
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="flex items-start gap-3 rounded-xl border p-3.5 cursor-pointer" :class="mode === 'all' ? 'border-primary bg-primary-soft/50' : 'border-line'">
          <input type="radio" name="reassignment_mode" value="all" x-model="mode" class="mt-1">
          <div>
            <div class="font-semibold text-sm text-ink">انتقال همه به یک نفر</div>
            <div class="text-xs text-ink-muted mt-0.5 num">هر <?= e(fa($owned)) ?> مشتری به یک کارشناس</div>
          </div>
        </label>
        <label class="flex items-start gap-3 rounded-xl border p-3.5 cursor-pointer" :class="mode === 'split' ? 'border-primary bg-primary-soft/50' : 'border-line'">
          <input type="radio" name="reassignment_mode" value="split" x-model="mode" class="mt-1">
          <div>
            <div class="font-semibold text-sm text-ink">تقسیم بین چند کارشناس</div>
            <div class="text-xs text-ink-muted mt-0.5">تعیین سهم عددی یا تقسیم مساوی</div>
          </div>
        </label>
      </div>

      <div x-show="mode === 'all'" class="space-y-2">
        <label class="label" for="target_user_id">کارشناس مقصد</label>
        <select id="target_user_id" name="target_user_id" x-model="targetId" class="select">
          <?php foreach ($targets as $t): ?>
            <option value="<?= e((string) $t['id']) ?>"><?= e($t['full_name']) ?> (<?= e($t['role_name_fa']) ?>)</option>
          <?php endforeach; ?>
        </select>
        <?= field_error('target_user_id') ?>
      </div>

      <div x-show="mode === 'split'" x-cloak class="space-y-3">
        <div class="flex items-center justify-between gap-2">
          <div class="text-xs">
            <span class="text-ink-muted">باقی‌مانده برای تقسیم:</span>
            <span class="font-bold num mr-1" :class="remaining === 0 ? 'text-emerald-600' : 'text-rose-600'" x-text="remaining"></span>
          </div>
          <button type="button" @click="splitEvenly()" class="btn-secondary text-xs py-1.5 px-3">تقسیم مساوی</button>
        </div>

        <div class="space-y-2">
          <?php foreach ($targets as $t): ?>
            <div class="flex items-center justify-between gap-3 rounded-xl border border-line px-3.5 py-2">
              <div>
                <div class="text-sm font-medium text-ink"><?= e($t['full_name']) ?></div>
                <div class="text-[11px] text-ink-muted"><?= e($t['role_name_fa']) ?></div>
              </div>
              <input
                type="number"
                min="0"
                max="<?= $owned ?>"
                dir="ltr"
                name="allocations[<?= e((string) $t['id']) ?>]"
                x-model.number="alloc[<?= e((string) $t['id']) ?>]"
                class="input w-24 text-center num"
              >
            </div>
          <?php endforeach; ?>
        </div>
        <?= field_error('allocations') ?>
      </div>
    <?php endif; ?>

    <div class="flex items-center justify-end gap-2 pt-3 border-t border-line">
      <a href="<?= e(url('/staff')) ?>" class="btn-secondary">انصراف</a>
      <?php if ($owned === 0 || !empty($targets)): ?>
        <button type="submit" class="btn-danger" :disabled="!canSubmit">
          <?= icon('trash', 'w-4 h-4') ?>
          <span>تأیید و حذف امن کارمند</span>
        </button>
      <?php endif; ?>
    </div>
  </form>
</div>
