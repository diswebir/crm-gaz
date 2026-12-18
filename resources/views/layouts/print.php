<?php
/** @var string $content */
$layout = $layout ?? 'a4'; // a4 | thermal
$settings = \App\Support\Settings::all();
$appName = ($settings['brand_name'] ?? '') !== '' ? $settings['brand_name'] : 'کارخانه گز';
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl">
<head>
<meta charset="utf-8">
<title>فاکتور — <?= e($appName) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
<style>
@page { size: <?= $layout === 'thermal' ? '80mm auto' : 'A4' ?>; margin: <?= $layout === 'thermal' ? '2mm' : '14mm' ?>; }
* { box-sizing: border-box; }
body { font-family: 'Vazirmatn', Tahoma, sans-serif; background: #fff; color: #111; margin: 0; font-size: <?= $layout === 'thermal' ? '11px' : '12.5px' ?>; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.inv { max-width: <?= $layout === 'thermal' ? '80mm' : '210mm' ?>; margin: 0 auto; padding: 10px; }
.inv-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 2px solid #222; padding-bottom: 10px; margin-bottom: 10px; }
.inv-head img { max-height: <?= $layout === 'thermal' ? '38px' : '64px' ?>; max-width: 45%; }
.inv-head h1 { font-size: <?= $layout === 'thermal' ? '13px' : '19px' ?>; margin: 0 0 4px; }
.inv-meta { font-size: <?= $layout === 'thermal' ? '10px' : '11px' ?>; line-height: 1.9; }
table.items { width: 100%; border-collapse: collapse; margin: 10px 0; }
.items th { background: #f0efec; border: 1px solid #d8d6d0; padding: 5px 6px; font-size: <?= $layout === 'thermal' ? '10px' : '11px' ?>; }
.items td { border: 1px solid #d8d6d0; padding: 5px 6px; text-align: center; font-variant-numeric: tabular-nums; }
.items td.desc, .items th.desc { text-align: right; }
.items thead { display: table-header-group; }
tr { page-break-inside: avoid; }
.totals { margin-left: auto; width: <?= $layout === 'thermal' ? '100%' : '62%' ?>; border-collapse: collapse; }
.totals td { padding: 4px 8px; border-bottom: 1px dashed #ccc; font-size: <?= $layout === 'thermal' ? '11px' : '12px' ?>; }
.totals tr.grand td { font-weight: 800; font-size: <?= $layout === 'thermal' ? '13px' : '15px' ?>; border-top: 2px solid #222; border-bottom: 0; }
.words { border: 1px solid #d8d6d0; border-radius: 6px; padding: 8px 10px; margin-top: 8px; font-size: <?= $layout === 'thermal' ? '10px' : '11.5px' ?>; line-height: 2; }
.inv-foot { margin-top: 14px; border-top: 1px solid #d8d6d0; padding-top: 8px; text-align: center; font-size: <?= $layout === 'thermal' ? '10px' : '11px' ?>; color: #333; line-height: 2; }
.sign-row { display: flex; justify-content: space-between; margin-top: 26px; font-size: 11px; }
.sign-box { width: 30%; border-top: 1px solid #555; text-align: center; padding-top: 6px; }
.no-print { margin: 12px auto; text-align: center; }
@media print { .no-print { display: none !important; } body { padding: 0; } }
</style>
</head>
<body>
<div class="no-print">
  <button id="btn-print" type="button" style="border:1px solid #b3540a;background:#b3540a;color:#fff;padding:10px 26px;border-radius:10px;cursor:pointer;font-family:inherit">🖨 چاپ / ذخیره PDF</button>
  <a href="<?= e(url('/sales/invoices')) ?>" style="margin-right:10px">بازگشت به فاکتورها</a>
</div>
<?= $content ?>
</body>
</html>
