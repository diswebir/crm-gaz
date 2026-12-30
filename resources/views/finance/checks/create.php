<?php
/** @var array $customers */
/** @var int $preselected */
/** @var array $invoices */
/** @var array $banks */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>ثبت چک صیادی</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/finance/checks')) ?>">بازگشت به چک‌ها</a></div>
</div>

<?php if (!$customers): ?>
  <div class="card"><p class="muted">هنوز مشتری‌ای ثبت نشده است؛ ابتدا مشتری را بسازید.</p></div>
<?php else: ?>
<form method="post" action="<?= e(url('/finance/checks')) ?>" enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <div class="dashboard-columns">
    <div>
      <div class="card" style="margin-bottom:var(--space-4)">
        <h2 class="card-title">مشتری و فاکتور</h2>
        <div class="form-grid">
          <div class="field span-2">
            <label for="customer_id">مشتری</label>
            <select class="input" name="customer_id" id="customer_id" required onchange="window.location='<?= e(url('/finance/checks/create')) ?>?customer_id='+this.value">
              <option value="">— انتخاب کنید —</option>
              <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $preselected === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['full_name']) ?> — <?= e($c['phone']) ?><?= $c['type'] === 'organization' ? ' (سازمانی)' : '' ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field span-2">
            <label for="invoice_id">فاکتور مرتبط <span class="muted small">(اختیاری)</span></label>
            <select class="input" name="invoice_id" id="invoice_id">
              <option value="">— بدون فاکتور —</option>
              <?php foreach ($invoices as $inv): ?><option value="<?= (int)$inv['id'] ?>"><?= e($inv['number']) ?> — <?= fa_money((int)$inv['grand_total']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="card">
        <h2 class="card-title">تصویر چک <span class="muted small">(اختیاری)</span></h2>
        <label class="field"><span>PNG / JPEG / WEBP — حداکثر ۲ مگابایت</span>
          <input class="input" type="file" name="image" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
        </label>
        <p class="muted small" style="margin-top:8px">تصویر چک فقط در سرور شما ذخیره می‌شود و در صفحهٔ جزئیات چک نمایش داده می‌شود.</p>
      </div>
    </div>

    <div>
      <div class="card" style="margin-bottom:var(--space-4)">
        <h2 class="card-title">مشخصات چک</h2>
        <div class="form-grid">
          <div class="field span-2">
            <label for="sayadi_id">شناسهٔ صیادی (۱۶ رقم) <span class="muted small">(اختیاری اما توصیه‌شده)</span></label>
            <input class="input" type="text" name="sayadi_id" id="sayadi_id" dir="ltr" style="text-align:left;letter-spacing:1.5px" inputmode="numeric" maxlength="24" placeholder="مثال: 1234567890123456">
            <span class="hint">فقط ساختار بررسی می‌شود؛ تأیید واقعی از سامانهٔ پیچک بانک مرکزی انجام می‌شود (پیامک <code dir="ltr">1*1*&lt;شناسه&gt;</code> به <code dir="ltr">701701</code> یا کد دستوری <code dir="ltr">*717*4#</code>).</span>
          </div>
          <div class="field">
            <label for="bank">بانک</label>
            <select class="input" name="bank" id="bank">
              <option value="">— انتخاب کنید —</option>
              <?php foreach ($banks as $b): ?><option value="<?= e($b) ?>"><?= e($b) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="branch">شعبه</label>
            <input class="input" type="text" name="branch" id="branch" maxlength="60" placeholder="مثال: مرکزی — تهران">
          </div>
          <div class="field">
            <label for="serial">شماره سریال چک</label>
            <input class="input" type="text" name="serial" id="serial" dir="ltr" style="text-align:left" maxlength="30" placeholder="مثال: ۳۵/۲۱۱۲۳۴۵۶۷">
          </div>
          <div class="field">
            <label for="amount">مبلغ (به ریال)</label>
            <input class="input" type="text" name="amount" id="amount" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثال: 50,000,000,000" required>
          </div>
          <div class="field span-2">
            <label for="issuer">صادرکنندهٔ چک</label>
            <input class="input" type="text" name="issuer" id="issuer" maxlength="150" placeholder="نام صادرکننده (برای مشتری حقوقی یا شخص ثالث)">
          </div>
          <div class="field">
            <label for="due_date">سررسید (جلالی)</label>
            <input class="input" type="text" name="due_date" id="due_date" dir="ltr" style="text-align:left" placeholder="1405/10/29" required>
          </div>
          <div class="field span-2">
            <label for="note">یادداشت</label>
            <textarea class="input" name="note" id="note" rows="2" placeholder="مثال: چک بابت تسویهٔ فاکتور…"></textarea>
          </div>
        </div>
      </div>

      <button class="btn btn-primary" type="submit">✓ ثبت چک</button>
    </div>
  </div>
</form>
<?php endif; ?>
