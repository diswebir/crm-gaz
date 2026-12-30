<?php
/** @var array $customers */
/** @var int $preselected */
/** @var array $invoices */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>طرح اقساطی جدید</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/finance/installments')) ?>">بازگشت به اقساط</a></div>
</div>

<?php if (!$customers): ?>
  <div class="card"><p class="muted">هنوز مشتری‌ای ثبت نشده است؛ ابتدا مشتری را بسازید.</p></div>
<?php else: ?>
<form method="post" action="<?= e(url('/finance/installments')) ?>">
  <?= Csrf::field() ?>
  <div class="card" style="margin-bottom:var(--space-4)">
    <h2 class="card-title">مشتری و فاکتور</h2>
    <div class="form-grid">
      <div class="field span-2">
        <label for="customer_id">مشتری</label>
        <select class="input" name="customer_id" id="customer_id" required onchange="window.location='<?= e(url('/finance/installments/create')) ?>?customer_id='+this.value">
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
        <span class="hint">برای بارگذاری فاکتورهای این مشتری، یک‌بار انتخاب را اعمال کنید.</span>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:var(--space-4)">
    <h2 class="card-title">مبلغ و سررسیدها</h2>
    <div class="form-grid">
      <div class="field">
        <label for="total_amount">مبلغ کل (به ریال)</label>
        <input class="input" type="text" name="total_amount" id="total_amount" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثال: 12,000,000,000" required>
      </div>
      <div class="field">
        <label for="down_payment">پیش‌پرداخت (به ریال)</label>
        <input class="input" type="text" name="down_payment" id="down_payment" dir="ltr" style="text-align:left" inputmode="numeric" placeholder="مثال: 2,000,000,000" value="0">
      </div>
      <div class="field">
        <label for="installment_count">تعداد اقساط <span class="muted small">(۱ تا ۱۲۰)</span></label>
        <input class="input" type="number" name="installment_count" id="installment_count" min="1" max="120" value="6" required>
      </div>
      <div class="field">
        <label for="first_due">سررسید اولین قسط (جلالی)</label>
        <input class="input" type="text" name="first_due" id="first_due" dir="ltr" style="text-align:left" placeholder="1405/10/29" pattern="[0-9۰-۹٠-٩\/]+" required>
        <span class="hint">مثال: <code>1405/10/29</code> — ارقام فارسی پذیرفته می‌شود.</span>
      </div>
      <div class="field span-2">
        <label for="note">یادداشت</label>
        <textarea class="input" name="note" id="note" rows="2" placeholder="مثال: قرارداد قسطی پسته اکبری عمده — تحویل هر ماه"></textarea>
      </div>
    </div>
    <p class="muted small" style="margin-top:8px">باقیماندهٔ مبلغ بین اقساط به‌طور مساوی تقسیم می‌شود؛ باقیماندهٔ ریالیِ آخر (به‌خاطر رند کردن) در قسط آخر می‌نشیند. سررسیدها ماه‌به‌ماه از تاریخ اولین قسط محاسبه می‌شوند (در صورت نیاز روز آخر ماه کوتاه می‌شود).</p>
  </div>

  <button class="btn btn-primary" type="submit">✓ ثبت طرح اقساطی</button>
</form>
<?php endif; ?>
