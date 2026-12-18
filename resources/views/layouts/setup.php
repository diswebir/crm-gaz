<?php
/** @var string $content */
$step = $step ?? 0; // 0=welcome 2=admin 3=branding 4=currency 5=theme
$steps = [1 => 'بررسی سیستم', 2 => 'مدیر ارشد', 3 => 'وایت‌لیبل', 4 => 'واحد پول', 5 => 'ظاهر'];
?>
<!DOCTYPE html>
<html lang="fa-IR" dir="rtl" data-palette="pistachio" data-mode="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب CRM گز</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-card" style="max-width:640px">
  <div class="auth-logo">
    <div class="avatar" style="width:56px;height:56px;font-size:1.4rem;margin:0 auto">گز</div>
    <h1 style="margin-top:14px">نصب CRM کارخانه گز</h1>
    <p>راه‌اندازی اولیه — فقط چند دقیقه طول می‌کشد</p>
  </div>
  <?php if ($step > 0): ?>
  <div class="steps" aria-hidden="true">
    <?php foreach ($steps as $n => $label): ?><div class="step<?= $n <= $step ? ' done' : '' ?>" title="<?= e($label) ?>"></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
  <?php if (!empty($flashError)): ?><div class="alert alert-error" role="alert"><?= e($flashError) ?></div><?php endif; ?>
  <?= $content ?>
</div>
</body>
</html>
