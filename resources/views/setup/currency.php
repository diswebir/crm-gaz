<div class="card">
  <h2 class="card-title">واحد پول</h2>
  <p class="muted small">تمام مبالغ به این واحد ذخیره و نمایش داده می‌شوند. تغییر بعدی واحد پول، مقادیر تاریخی را تبدیل <b>نمی‌کند</b>.</p>
  <form method="post" action="<?= e(url('/setup/currency')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <label class="checkbox-row" style="padding:12px;border:1px solid var(--color-border);border-radius:10px;margin-bottom:10px;cursor:pointer">
      <input type="radio" name="currency" value="TOMAN" <?= $currency === 'TOMAN' ? 'checked' : '' ?>>
      <span><b>تومان (پیشنهادی)</b><br><span class="muted small">مبالغ گرد و رایج در فاکتورهای داخل ایران — مثال: ۱٬۲۵۰٬۰۰۰ تومان</span></span>
    </label>
    <label class="checkbox-row" style="padding:12px;border:1px solid var(--color-border);border-radius:10px;cursor:pointer">
      <input type="radio" name="currency" value="RIAL" <?= $currency === 'RIAL' ? 'checked' : '' ?>>
      <span><b>ریال</b><br><span class="muted small">مبالغ رسمی بانکی و ثبتی — مثال: ۱۲٬۵۰۰٬۰۰۰ ریال</span></span>
    </label>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">ادامه ← ظاهر و تم</button>
    </div>
  </form>
</div>
