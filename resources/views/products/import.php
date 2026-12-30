<?php
/** @var array $typeLabels */
/** @var array $nutLabels */
/** @var array|null $preview */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>ایمپورت گروهی محصولات <span class="muted small">CSV / XLSX — FR-01</span></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/products')) ?>">بازگشت به محصولات</a></div>
</div>

<div class="dashboard-columns">
  <div>
    <div class="card" style="margin-bottom:var(--space-4)">
      <h2 class="card-title">① دانلود قالب نمونه</h2>
      <p class="muted small">ستون‌ها به همین ترتیب: <code dir="ltr">sku, name, product_type, nut_type, nut_percent, weight_g, packaging, base_price, price_online, price_wholesale, stock, low_stock_threshold, batch_no, expiry_date</code></p>
      <div class="actions" style="margin-top:10px">
        <a class="btn btn-primary" href="<?= e(url('/products/import/template?format=csv')) ?>">⬇ قالب CSV</a>
        <a class="btn btn-ghost" href="<?= e(url('/products/import/template?format=xlsx')) ?>">⬇ قالب Excel (XLSX)</a>
      </div>
      <ul class="muted small" style="margin:12px 0 0;line-height:2">
        <li>نمایش enumها: نوع محصول = <?php foreach ($typeLabels as $k => $l): ?><code><?= e($k) ?></code> (<?= e($l) ?>)<?php endforeach; ?> یا برچسب فارسی همان‌ها.</li>
        <li>نوع مغز = <?php foreach ($nutLabels as $k => $l): ?><code><?= e($k) ?></code> (<?= e($l) ?>)<?php endforeach; ?></li>
        <li>تاریخ انقضا جلالی است (مثال: <code>1405/06/30</code>)؛ ارقام فارسی/عربی پذیرفته می‌شود.</li>
        <li>CSV با BOM ذخیره کنید تا اکسل فارسی را درست باز کند؛ جداکنندهٔ «,» یا «;» تشخیص داده می‌شود.</li>
      </ul>
    </div>

    <div class="card">
      <h2 class="card-title">② بارگذاری فایل</h2>
      <form method="post" action="<?= e(url('/products/import/preview')) ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <label class="field"><span>فایل CSV یا XLSX (حداکثر ۸ مگابایت، ۲۰۰۰ ردیف)</span>
          <input class="input" type="file" name="import_file" accept=".csv,.xlsx,.txt" required>
        </label>
        <label class="checkbox-row" style="margin:10px 0"><input type="checkbox" name="update_existing" value="1" checked> به‌روزرسانی محصولات موجود با SKU یکسان (در غیر این‌صورت خطا می‌گیرد)</label>
        <button class="btn btn-primary" type="submit">پیش‌نمایش و اعتبارسنجی</button>
      </form>
    </div>
  </div>

  <div>
    <?php if ($preview): ?>
    <div class="card">
      <h2 class="card-title">③ پیش‌نمایش <span class="muted small">(<?= fa_digits($preview['totalRows']) ?> ردیف — ۱۰۰ ردیف اول)</span></h2>
      <div class="kpi-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:12px">
        <div class="kpi-card"><div class="kpi-card__label">محصول جدید</div><div class="kpi-card__value"><?= fa_digits($preview['stats']['new']) ?></div></div>
        <div class="kpi-card"><div class="kpi-card__label">به‌روزرسانی</div><div class="kpi-card__value"><?= fa_digits($preview['stats']['update']) ?></div></div>
        <div class="kpi-card"><div class="kpi-card__label">ردیف خطادار</div><div class="kpi-card__value" style="color:var(--color-danger)"><?= fa_digits($preview['stats']['error']) ?></div></div>
      </div>
      <div class="table-wrap" style="max-height:480px;overflow:auto">
        <table class="table">
          <thead><tr><th>ردیف</th><th>وضعیت</th><th>نام</th><th>SKU</th><th>خطاها</th></tr></thead>
          <tbody>
            <?php foreach ($preview['rows'] as $r): ?>
              <tr>
                <td dir="ltr"><?= (int)$r['row'] ?></td>
                <td>
                  <?php if ($r['status'] === 'new'): ?><span class="badge badge-active">جدید</span>
                  <?php elseif ($r['status'] === 'update'): ?><span class="badge badge-partial">به‌روزرسانی</span>
                  <?php else: ?><span class="badge badge-unpaid">خطا</span><?php endif; ?>
                </td>
                <td><?= e($r['data']['name']) ?></td>
                <td dir="ltr"><?= e($r['data']['sku'] !== '' ? $r['data']['sku'] : '—') ?></td>
                <td class="small" style="color:var(--color-danger)"><?= e(implode(' ؛ ', $r['errors'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($preview['stats']['error'] > 0): ?>
        <form method="post" action="<?= e(url('/products/import/errors-csv')) ?>" style="margin-top:10px"><?= Csrf::field() ?>
          <button class="btn btn-ghost" type="submit">⬇ دانلود گزارش خطاها (CSV)</button>
        </form>
      <?php endif; ?>
      <form method="post" action="<?= e(url('/products/import/commit')) ?>" style="margin-top:10px" data-confirm="<?= $preview['stats']['error'] > 0 ? 'ردیف‌های خطادار نادیده گرفته می‌شوند؛ ادامه می‌دهید؟' : 'ایمپورت انجام شود؟' ?>"><?= Csrf::field() ?>
        <button class="btn btn-primary" type="submit"<?= $preview['stats']['new'] + $preview['stats']['update'] === 0 ? ' disabled' : '' ?>>✓ اعمال ایمپورت (<?= fa_digits($preview['stats']['new'] + $preview['stats']['update']) ?> ردیف سالم)</button>
      </form>
      <p class="muted small" style="margin-top:8px">تا قبل از این دکمه هیچ تغییری در دیتابیس اعمال نمی‌شود.</p>
    </div>
    <?php else: ?>
    <div class="card">
      <h2 class="card-title">راهنمای سریع</h2>
      <ol class="muted small" style="line-height:2.1;margin:0;padding-inline-start:18px">
        <li>قالب را دانلود و با اکسل یا هر ویرایشگر CSV پر کنید.</li>
        <li>فایل را در بخش ② بارگذاری کنید؛ اعتبارسنجی بدون هیچ تغییری در دیتابیس انجام می‌شود.</li>
        <li>نتیجهٔ هر ردیف (جدید / به‌روزرسانی / خطا) را در پیش‌نمایش ببینید و خطاها را با فایل CSV دانلودی اصلاح کنید.</li>
        <li>با «اعمال ایمپورت» همهٔ ردیف‌های سالم در یک تراکنش ثبت می‌شوند؛ موجودی اولیه در دفترچهٔ انبار (stock_movements) می‌نشیند.</li>
      </ol>
    </div>
    <?php endif; ?>
  </div>
</div>
