<?php
$iid = (int) ($invoice['id'] ?? 0);
$fmt = (string) ($format ?? 'a4');
$tw = (int) ($thermalWidth ?? 80);
$pageCss = $fmt === 'thermal'
    ? '@page { size: ' . ($tw === 58 ? '58mm' : '80mm') . ' auto; margin: 0; }'
    : '@page { size: A4 portrait; margin: 0; }';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title ?? 'چاپ فاکتور') ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/print.css')) ?>">
  <style><?= $pageCss ?></style>
</head>
<body>
  <div class="no-print-bar">
    <div>
      <strong><?= e($invoice['doc_type'] === 'proforma' ? 'پیش‌فاکتور' : 'فاکتور فروش') ?></strong>
      <span class="ltr"><?= e($invoice['invoice_number']) ?></span>
    </div>
    <div class="actions">
      <a href="<?= e(url('/invoices/' . $iid . '/print?format=a4')) ?>" class="<?= $fmt === 'a4' ? 'active' : '' ?>">قالب A4</a>
      <a href="<?= e(url('/invoices/' . $iid . '/print?format=thermal&width=80')) ?>" class="<?= ($fmt === 'thermal' && $tw === 80) ? 'active' : '' ?>">حرارتی ۸۰mm</a>
      <a href="<?= e(url('/invoices/' . $iid . '/print?format=thermal&width=58')) ?>" class="<?= ($fmt === 'thermal' && $tw === 58) ? 'active' : '' ?>">حرارتی ۵۸mm</a>
      <a href="<?= e(url('/invoices/' . $iid . '/pdf?format=' . $fmt . ($fmt === 'thermal' ? '&width=' . $tw : '') . '&download=1')) ?>">دانلود PDF</a>
      <button type="button" class="primary" onclick="window.print()">چاپ</button>
      <a href="<?= e(url('/invoices/' . $iid)) ?>">بازگشت</a>
    </div>
  </div>
  <?= $content ?>
  <?php if (!empty($autoPrint)): ?>
    <script>window.addEventListener('load', function () { window.print(); });</script>
  <?php endif; ?>
</body>
</html>
