<?php
$isEdit = $customer !== null;
$cid = $isEdit ? (int) $customer['id'] : 0;
$action = $isEdit ? url('/customers/' . $cid) : url('/customers');
$selectedType = old('customer_type', $customer['customer_type'] ?? 'individual');
$selectedChannel = old('channel', $customer['channel'] ?? 'in_person');
$selectedShipping = (string) old('default_shipping_method_id', (string) ($customer['default_shipping_method_id'] ?? ''));
$selectedAssignee = (string) old('assigned_to', (string) ($customer['assigned_to'] ?? ($currentUser['id'] ?? '')));
$birthJalaliDefault = (!empty($customer['birth_date'])) ? \App\Core\Jalali::format($customer['birth_date'], 'Y/m/d', 'Asia/Tehran', false) : '';
?>
<div class="space-y-5 max-w-3xl" x-data="{
  customerType: <?= e(json_encode($selectedType)) ?>,
  dupWarning: '',
  timer: null,
  scheduleCheck() {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.runCheck(), 450);
  },
  async runCheck() {
    const phone = this.$refs.phone ? this.$refs.phone.value.trim() : '';
    const nid = this.$refs.nid ? this.$refs.nid.value.trim() : '';
    if (phone.length < 7 && nid.length < 10) { this.dupWarning = ''; return; }
    try {
      const params = new URLSearchParams({ phone, national_id: nid, exclude_id: '<?= $cid ?>' });
      const res = await fetch('<?= e(url('/api/v1/customers/check-duplicate')) ?>?' + params.toString(), { headers: { 'Accept': 'application/json' } });
      if (!res.ok) return;
      const json = await res.json();
      if (json.ok && json.data && json.data.exists) {
        if (json.data.full_name) {
          this.dupWarning = 'مشتری تکراری: ' + json.data.full_name + (json.data.assignee_name ? ' (کارشناس: ' + json.data.assignee_name + ')' : '');
        } else {
          this.dupWarning = 'مشتری با این شماره تماس یا کد ملی قبلاً در سیستم ثبت شده است.';
        }
      } else {
        this.dupWarning = '';
      }
    } catch (_) {}
  }
}">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink"><?= $isEdit ? 'ویرایش مشتری' : 'ثبت مشتری جدید' ?></h1>
      <p class="text-xs text-ink-muted mt-1"><?= $isEdit ? e($customer['full_name']) : 'مشخصات مشتری حقیقی یا سازمانی را وارد کنید.' ?></p>
    </div>
    <a href="<?= e($isEdit ? url('/customers/' . $cid) : url('/customers')) ?>" class="btn-secondary">بازگشت</a>
  </div>

  <div x-show="dupWarning !== ''" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/60 dark:text-amber-200 flex items-center gap-2">
    <?= icon('alert', 'w-4 h-4 shrink-0') ?>
    <span x-text="dupWarning"></span>
  </div>

  <form method="post" action="<?= e($action) ?>" class="card card-body space-y-5">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div>
        <label class="label" for="customer_type">نوع مشتری *</label>
        <select id="customer_type" name="customer_type" x-model="customerType" class="select <?= has_error('customer_type') ? 'input-error' : '' ?>">
          <?php foreach ($types as $k => $lbl): ?>
            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error('customer_type') ?>
      </div>
      <div>
        <label class="label" for="channel">کانال فروش *</label>
        <select id="channel" name="channel" class="select <?= has_error('channel') ? 'input-error' : '' ?>">
          <?php foreach ($channels as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $selectedChannel === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error('channel') ?>
      </div>
      <?php if ($canAssign): ?>
        <div>
          <label class="label" for="assigned_to">کارشناس مسئول</label>
          <select id="assigned_to" name="assigned_to" class="select <?= has_error('assigned_to') ? 'input-error' : '' ?>">
            <?php foreach ($staffList as $s): ?>
              <option value="<?= e((string) $s['id']) ?>" <?= $selectedAssignee === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_error('assigned_to') ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="label" for="full_name" x-text="customerType === 'organization' ? 'نام و نام خانوادگی رابط *' : 'نام و نام خانوادگی *'"></label>
        <input id="full_name" name="full_name" type="text" required value="<?= e(old('full_name', $customer['full_name'] ?? '')) ?>" class="input <?= has_error('full_name') ? 'input-error' : '' ?>">
        <?= field_error('full_name') ?>
      </div>
      <div x-show="customerType === 'organization'" x-cloak>
        <label class="label" for="company_name">نام شرکت / سازمان *</label>
        <input id="company_name" name="company_name" type="text" :required="customerType === 'organization'" value="<?= e(old('company_name', $customer['company_name'] ?? '')) ?>" class="input <?= has_error('company_name') ? 'input-error' : '' ?>">
        <?= field_error('company_name') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div>
        <label class="label" for="phone">شماره تماس اصلی *</label>
        <input id="phone" name="phone" x-ref="phone" @input="scheduleCheck()" type="tel" dir="ltr" required value="<?= e(old('phone', $customer['phone'] ?? '')) ?>" class="input num <?= has_error('phone') ? 'input-error' : '' ?>" placeholder="09123456789">
        <?= field_error('phone') ?>
      </div>
      <div>
        <label class="label" for="secondary_phone">شماره تماس دوم</label>
        <input id="secondary_phone" name="secondary_phone" type="tel" dir="ltr" value="<?= e(old('secondary_phone', $customer['secondary_phone'] ?? '')) ?>" class="input num <?= has_error('secondary_phone') ? 'input-error' : '' ?>" placeholder="03132220000">
        <?= field_error('secondary_phone') ?>
      </div>
      <div>
        <label class="label" for="national_id" x-text="customerType === 'organization' ? 'شناسه ملی (اختیاری)' : 'کد ملی ۱۰ رقمی (اختیاری)'"></label>
        <input id="national_id" name="national_id" x-ref="nid" @input="scheduleCheck()" type="text" dir="ltr" value="<?= e(old('national_id', $customer['national_id'] ?? '')) ?>" class="input num <?= has_error('national_id') ? 'input-error' : '' ?>">
        <?= field_error('national_id') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div>
        <label class="label" for="birth_date_jalali">تاریخ تولد (شمسی)</label>
        <input id="birth_date_jalali" name="birth_date_jalali" type="text" dir="ltr" value="<?= e(old('birth_date_jalali', $birthJalaliDefault)) ?>" class="input num <?= has_error('birth_date_jalali') ? 'input-error' : '' ?>" placeholder="1370/05/12">
        <?= field_error('birth_date_jalali') ?>
      </div>
      <div>
        <label class="label" for="email">ایمیل (اختیاری)</label>
        <input id="email" name="email" type="email" dir="ltr" value="<?= e(old('email', $customer['email'] ?? '')) ?>" class="input <?= has_error('email') ? 'input-error' : '' ?>">
        <?= field_error('email') ?>
      </div>
      <div>
        <label class="label" for="default_shipping_method_id">روش ارسال پیش‌فرض</label>
        <select id="default_shipping_method_id" name="default_shipping_method_id" class="select <?= has_error('default_shipping_method_id') ? 'input-error' : '' ?>">
          <option value="">انتخاب نشده</option>
          <?php foreach ($shippingMethods as $sm): ?>
            <option value="<?= e((string) $sm['id']) ?>" <?= $selectedShipping === (string) $sm['id'] ? 'selected' : '' ?>><?= e($sm['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error('default_shipping_method_id') ?>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-line">
      <div>
        <label class="label" for="province">استان</label>
        <input id="province" name="province" type="text" value="<?= e(old('province', $customer['province'] ?? '')) ?>" class="input" placeholder="اصفهان">
      </div>
      <div>
        <label class="label" for="city">شهر</label>
        <input id="city" name="city" type="text" value="<?= e(old('city', $customer['city'] ?? '')) ?>" class="input" placeholder="اصفهان">
      </div>
      <div>
        <label class="label" for="postal_code">کد پستی ۱۰ رقمی</label>
        <input id="postal_code" name="postal_code" type="text" dir="ltr" value="<?= e(old('postal_code', $customer['postal_code'] ?? '')) ?>" class="input num <?= has_error('postal_code') ? 'input-error' : '' ?>">
        <?= field_error('postal_code') ?>
      </div>
    </div>

    <div>
      <label class="label" for="address">نشانی کامل</label>
      <textarea id="address" name="address" rows="2" class="textarea"><?= e(old('address', $customer['address'] ?? '')) ?></textarea>
    </div>

    <div>
      <label class="label" for="notes_summary">خلاصه یادداشت (اختیاری)</label>
      <textarea id="notes_summary" name="notes_summary" rows="2" class="textarea" placeholder="ترجیحات مشتری، زمان مناسب تماس..."><?= e(old('notes_summary', $customer['notes_summary'] ?? '')) ?></textarea>
    </div>

    <div class="flex items-center justify-end gap-2 pt-3 border-t border-line">
      <a href="<?= e($isEdit ? url('/customers/' . $cid) : url('/customers')) ?>" class="btn-secondary">انصراف</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'ذخیره تغییرات' : 'ثبت مشتری' ?></button>
    </div>
  </form>
</div>
