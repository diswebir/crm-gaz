<?php
$step = (int) ($wizardStep ?? 1);
$steps = [
    1 => 'سرور و دیتابیس',
    2 => 'حساب مدیرکل',
    3 => 'برندینگ وایت‌لیبل',
    4 => 'ارز و فاکتور',
    5 => 'تم و نصب نهایی',
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= e(\App\Core\Themes::sanitizePalette($themePalette ?? null)) ?>" data-mode="<?= e(\App\Core\Themes::sanitizeMode($themeMode ?? null)) ?>">
<head>
  <title><?= e(($title ?? 'ویزارد نصب') . ' | نصب سیستم CRM گز') ?></title>
  <?= $view->partial('partials/theme_head', get_defined_vars()) ?>
</head>
<body class="bg-canvas text-ink min-h-screen py-8 px-4">
  <div class="max-w-3xl mx-auto">
    <div class="text-center mb-6">
      <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-primary text-primary-fg font-bold text-xl mb-3 shadow-soft">گ</div>
      <h1 class="text-xl font-bold text-ink">راه‌اندازی سیستم CRM کارخانه گز</h1>
      <p class="text-xs text-ink-muted mt-1">نصب آسان در ۵ مرحله بدون نیاز به ترمینال</p>
    </div>

    <ol class="grid grid-cols-5 gap-2 mb-6" aria-label="مراحل نصب">
      <?php foreach ($steps as $num => $label): ?>
        <?php
        $done = $num < $step;
        $current = $num === $step;
        ?>
        <li class="flex flex-col items-center text-center gap-1.5">
          <span class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold num border transition-colors <?= $done ? 'bg-primary text-primary-fg border-primary' : ($current ? 'bg-primary-soft text-primary border-primary' : 'bg-surface text-ink-muted border-line') ?>">
            <?= $done ? icon('check', 'w-4 h-4') : e(fa($num)) ?>
          </span>
          <span class="text-[11px] leading-tight hidden sm:block <?= $current ? 'text-ink font-semibold' : 'text-ink-muted' ?>"><?= e($label) ?></span>
        </li>
      <?php endforeach; ?>
    </ol>

    <?= $view->partial('partials/flash', get_defined_vars()) ?>

    <div class="card">
      <div class="card-body p-6 sm:p-8">
        <?= $content ?>
      </div>
    </div>
  </div>
</body>
</html>
