<?php
$curr = (string) ($currencyCode ?? 'IRT');
$unitLabel = \App\Core\Money::unitLabel($curr);
?>
<div class="space-y-5 max-w-5xl" x-data="{
  editing: null,
  openEdit(m) {
    this.editing = { id: m.id, name: m.name, code: m.code || '', default_fee: m.default_fee, sort_order: m.sort_order, is_active: String(m.is_active) };
  }
}">
  <div>
    <h1 class="text-xl font-bold text-ink">مدیریت روش‌های ارسال</h1>
    <p class="text-xs text-ink-muted mt-1">روش‌های ارسال و هزینه پیش‌فرض آن‌ها در فرم ثبت مشتری و صدور فاکتور استفاده می‌شوند.</p>
  </div>

  <!-- Add new method -->
  <div class="card">
    <div class="card-header">
      <h2 class="font-bold text-sm text-ink">افزودن روش ارسال جدید</h2>
    </div>
    <div class="card-body">
      <form method="post" action="<?= e(url('/shipping-methods')) ?>" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <?= csrf_field() ?>
        <div class="lg:col-span-2">
          <label class="label" for="new_name">نام روش ارسال *</label>
          <input id="new_name" name="name" type="text" required value="<?= e(old('name')) ?>" class="input <?= has_error('name') ? 'input-error' : '' ?>" placeholder="مثلاً: چاپار">
          <?= field_error('name') ?>
        </div>
        <div>
          <label class="label" for="new_code">کد انگلیسی (اختیاری)</label>
          <input id="new_code" name="code" type="text" dir="ltr" value="<?= e(old('code')) ?>" class="input font-mono <?= has_error('code') ? 'input-error' : '' ?>" placeholder="chapar">
          <?= field_error('code') ?>
        </div>
        <div>
          <label class="label" for="new_fee">هزینه پیش‌فرض (<?= e($unitLabel) ?>)</label>
          <input id="new_fee" name="default_fee" type="text" dir="ltr" value="<?= e(old('default_fee', '0')) ?>" class="input num <?= has_error('default_fee') ? 'input-error' : '' ?>">
          <?= field_error('default_fee') ?>
        </div>
        <div>
          <label class="label" for="new_sort">ترتیب نمایش</label>
          <input id="new_sort" name="sort_order" type="text" dir="ltr" value="<?= e(old('sort_order', '10')) ?>" class="input num">
        </div>
        <div>
          <button type="submit" class="btn-primary w-full">
            <?= icon('plus', 'w-4 h-4') ?>
            <span>افزودن</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Table -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th>ترتیب</th>
            <th>نام روش ارسال</th>
            <th>کد</th>
            <th>هزینه پیش‌فرض</th>
            <th>وضعیت</th>
            <th class="text-left">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($methods)): ?>
            <tr>
              <td colspan="6" class="text-center py-8 text-xs text-ink-muted">هیچ روش ارسالی ثبت نشده است.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($methods as $m): ?>
              <?php
              $mid = (int) $m['id'];
              $active = (int) $m['is_active'] === 1;
              $payload = [
                  'id' => $mid,
                  'name' => (string) $m['name'],
                  'code' => (string) ($m['code'] ?? ''),
                  'default_fee' => (int) $m['default_fee'],
                  'sort_order' => (int) $m['sort_order'],
                  'is_active' => $active ? 1 : 0,
              ];
              ?>
              <tr>
                <td class="num text-xs text-ink-muted"><?= e(fa((int) $m['sort_order'])) ?></td>
                <td class="font-semibold text-ink"><?= e($m['name']) ?></td>
                <td dir="ltr" class="text-xs font-mono text-ink-muted"><?= e($m['code'] ?: '—') ?></td>
                <td class="num text-xs font-medium text-ink">
                  <?= (int) $m['default_fee'] > 0 ? e(money((int) $m['default_fee'], $curr)) : 'رایگان / توافقی' ?>
                </td>
                <td>
                  <span class="<?= $active ? 'badge-success' : 'badge-neutral' ?>"><?= $active ? 'فعال' : 'غیرفعال' ?></span>
                </td>
                <td class="text-left">
                  <div class="flex items-center justify-end gap-1.5">
                    <button type="button" @click="openEdit(<?= e(json_encode($payload, JSON_UNESCAPED_UNICODE)) ?>)" class="btn-ghost px-2 py-1 text-xs">ویرایش</button>
                    <form method="post" action="<?= e(url('/shipping-methods/' . $mid . '/toggle')) ?>" class="inline">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-ghost px-2 py-1 text-xs <?= $active ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' ?>">
                        <?= $active ? 'غیرفعال' : 'فعال' ?>
                      </button>
                    </form>
                    <form method="post" action="<?= e(url('/shipping-methods/' . $mid . '/delete')) ?>" class="inline" onsubmit="return confirm('آیا از حذف این روش ارسال مطمئن هستید؟');">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn-ghost px-2 py-1 text-xs text-rose-600 dark:text-rose-400">حذف</button>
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

  <!-- Edit modal -->
  <div x-show="editing !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="editing = null">
    <div class="card w-full max-w-md" @click.outside="editing = null" x-if="editing !== null">
      <div class="card-header flex items-center justify-between">
        <h3 class="font-bold text-sm text-ink">ویرایش روش ارسال</h3>
        <button type="button" @click="editing = null" class="btn-ghost p-1"><?= icon('x', 'w-4 h-4') ?></button>
      </div>
      <form method="post" :action="editing ? '<?= e(url('/shipping-methods')) ?>/' + editing.id : '#'" class="card-body space-y-3">
        <?= csrf_field() ?>
        <div>
          <label class="label">نام روش ارسال *</label>
          <input type="text" name="name" required class="input" :value="editing ? editing.name : ''">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="label">کد انگلیسی</label>
            <input type="text" name="code" dir="ltr" class="input font-mono" :value="editing ? editing.code : ''">
          </div>
          <div>
            <label class="label">ترتیب نمایش</label>
            <input type="text" name="sort_order" dir="ltr" class="input num" :value="editing ? editing.sort_order : 0">
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="label">هزینه پیش‌فرض (<?= e($unitLabel) ?>)</label>
            <input type="text" name="default_fee" dir="ltr" class="input num" :value="editing ? editing.default_fee : 0">
          </div>
          <div>
            <label class="label">وضعیت</label>
            <select name="is_active" class="select">
              <option value="1" :selected="editing && editing.is_active === '1'">فعال</option>
              <option value="0" :selected="editing && editing.is_active === '0'">غیرفعال</option>
            </select>
          </div>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" @click="editing = null" class="btn-secondary">انصراف</button>
          <button type="submit" class="btn-primary">ذخیره</button>
        </div>
      </form>
    </div>
  </div>
</div>
