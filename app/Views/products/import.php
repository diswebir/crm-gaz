<?php
use App\Services\ProductImportService;
$curr = (string) ($currencyCode ?? 'IRT');
?>
<div class="space-y-5 max-w-5xl">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-ink">ورود گروهی محصولات (Excel / CSV)</h1>
      <p class="text-xs text-ink-muted mt-1">ابتدا فایل نمونه را دانلود و تکمیل کنید، سپس با پیش‌نمایش اعتبارسنجی سطربه‌سطر ثبت نمایید.</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <a href="<?= e(url('/products/import/template?format=xlsx')) ?>" class="btn-secondary text-xs">
        <?= icon('download', 'w-4 h-4') ?>
        <span>نمونه اکسل (.xlsx)</span>
      </a>
      <a href="<?= e(url('/products/import/template?format=csv')) ?>" class="btn-secondary text-xs">
        <?= icon('download', 'w-4 h-4') ?>
        <span>نمونه CSV</span>
      </a>
      <a href="<?= e(url('/products')) ?>" class="btn-ghost text-xs">بازگشت</a>
    </div>
  </div>

  <!-- Upload form -->
  <form method="post" action="<?= e(url('/products/import/preview')) ?>" enctype="multipart/form-data" class="card card-body space-y-4">
    <?= csrf_field() ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
      <div class="md:col-span-1">
        <label class="label" for="import_file">انتخاب فایل (.xlsx یا .csv) *</label>
        <input id="import_file" name="file" type="file" accept=".xlsx,.csv" required class="input text-xs py-2">
        <?= field_error('file') ?>
      </div>
      <div>
        <label class="label" for="import_mode">رفتار با کد کالاهای تکراری (SKU)</label>
        <select id="import_mode" name="mode" class="select text-xs">
          <option value="upsert" <?= ($preview['mode'] ?? 'upsert') === 'upsert' ? 'selected' : '' ?>>افزودن جدید + به‌روزرسانی کالاهای موجود</option>
          <option value="create_only" <?= ($preview['mode'] ?? '') === 'create_only' ? 'selected' : '' ?>>فقط افزودن جدید (خطا برای SKU تکراری)</option>
        </select>
      </div>
      <div>
        <button type="submit" class="btn-primary w-full text-xs">
          <?= icon('upload', 'w-4 h-4') ?>
          <span>بررسی و پیش‌نمایش فایل</span>
        </button>
      </div>
    </div>
    <p class="text-[11px] text-ink-muted">
      ستون‌های مورد انتظار به‌ترتیب: <?= e(implode(' | ', array_values(ProductImportService::COLUMNS))) ?> (حداکثر ۵ مگابایت / ۲۰۰۰ ردیف؛ در حالت به‌روزرسانی موجودی انبار تغییر نمی‌کند و تنها مشخصات/قیمت‌ها به‌روز می‌شوند).
    </p>
  </form>

  <?php if (!empty($preview)): ?>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="card card-body py-3.5">
        <div class="text-xs text-ink-muted">کل ردیف‌های بررسی‌شده</div>
        <div class="text-xl font-bold text-ink num mt-1"><?= e(fa($preview['total_rows'])) ?></div>
      </div>
      <div class="card card-body py-3.5">
        <div class="text-xs text-ink-muted">ردیف‌های معتبر (آماده ثبت)</div>
        <div class="text-xl font-bold text-emerald-600 num mt-1"><?= e(fa($preview['valid_count'])) ?></div>
      </div>
      <div class="card card-body py-3.5">
        <div class="text-xs text-ink-muted">ردیف‌های دارای خطا (رد می‌شوند)</div>
        <div class="text-xl font-bold <?= $preview['error_count'] > 0 ? 'text-rose-600' : 'text-ink-muted' ?> num mt-1"><?= e(fa($preview['error_count'])) ?></div>
      </div>
    </div>

    <?php if ($preview['valid_count'] > 0): ?>
      <form method="post" action="<?= e(url('/products/import/commit')) ?>" class="card card-body py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-primary-soft/40 border-primary/30">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($preview['token']) ?>">
        <div class="text-xs text-ink">
          آیا مایل به ثبت نهایی <strong class="num"><?= e(fa($preview['valid_count'])) ?></strong> ردیف معتبر هستید؟ (ردیف‌های دارای خطا نادیده گرفته می‌شوند.)
        </div>
        <button type="submit" class="btn-primary text-xs shrink-0">
          <?= icon('check', 'w-4 h-4') ?>
          <span>تأیید و ثبت نهایی</span>
        </button>
      </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
      <div class="card-header"><h2 class="font-bold text-sm text-ink">جزئیات اعتبارسنجی سطربه‌سطر</h2></div>
      <div class="overflow-x-auto">
        <table class="data-table">
          <thead>
            <tr>
              <th>سطر</th>
              <th>کد کالا</th>
              <th>نام محصول</th>
              <th>قیمت حضوری</th>
              <th>موجودی</th>
              <th>عملیات</th>
              <th>وضعیت / خطاها</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($preview['rows'] as $row): ?>
              <tr>
                <td class="num text-xs text-ink-muted"><?= e(fa($row['line'])) ?></td>
                <td dir="ltr" class="font-mono text-xs"><?= e($row['sku'] ?: '—') ?></td>
                <td class="text-xs font-semibold text-ink"><?= e($row['name'] ?: '—') ?></td>
                <td class="num text-xs"><?= e(money((int) $row['price_retail'], $curr, false)) ?></td>
                <td class="num text-xs"><?= e(fa((int) $row['stock_qty'])) ?></td>
                <td>
                  <span class="<?= $row['action'] === 'update' ? 'badge-info' : 'badge-neutral' ?>">
                    <?= $row['action'] === 'update' ? 'به‌روزرسانی' : 'جدید' ?>
                  </span>
                </td>
                <td class="text-xs">
                  <?php if ($row['valid']): ?>
                    <span class="badge-success">معتبر</span>
                  <?php else: ?>
                    <ul class="list-disc list-inside text-rose-600 space-y-0.5">
                      <?php foreach ($row['errors'] as $err): ?>
                        <li><?= e($err) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
