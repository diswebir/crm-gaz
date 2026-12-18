<?php
$flashSuccess = $flash['success'] ?? null;
$flashError = $flash['error'] ?? null;
$flashWarning = $flash['warning'] ?? null;
$flashInfo = $flash['info'] ?? null;
?>
<?php if ($flashSuccess || $flashError || $flashWarning || $flashInfo): ?>
<div class="space-y-2.5 mb-5" x-data="{ open: true }" x-show="open" x-transition>
  <?php if ($flashSuccess): ?>
  <div class="flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/60 dark:text-emerald-200" role="status">
    <div class="flex items-center gap-2.5 text-sm"><?= icon('check', 'w-4 h-4 shrink-0') ?><span><?= e($flashSuccess) ?></span></div>
    <button type="button" @click="open = false" class="opacity-60 hover:opacity-100" aria-label="بستن"><?= icon('x', 'w-4 h-4') ?></button>
  </div>
  <?php endif; ?>
  <?php if ($flashError): ?>
  <div class="flex items-start justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/60 dark:text-rose-200" role="alert">
    <div class="flex items-center gap-2.5 text-sm"><?= icon('alert', 'w-4 h-4 shrink-0') ?><span><?= e($flashError) ?></span></div>
    <button type="button" @click="open = false" class="opacity-60 hover:opacity-100" aria-label="بستن"><?= icon('x', 'w-4 h-4') ?></button>
  </div>
  <?php endif; ?>
  <?php if ($flashWarning): ?>
  <div class="flex items-start justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/60 dark:text-amber-200" role="status">
    <div class="flex items-center gap-2.5 text-sm"><?= icon('alert', 'w-4 h-4 shrink-0') ?><span><?= e($flashWarning) ?></span></div>
    <button type="button" @click="open = false" class="opacity-60 hover:opacity-100" aria-label="بستن"><?= icon('x', 'w-4 h-4') ?></button>
  </div>
  <?php endif; ?>
  <?php if ($flashInfo): ?>
  <div class="flex items-start justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/60 dark:text-sky-200" role="status">
    <div class="flex items-center gap-2.5 text-sm"><?= icon('alert', 'w-4 h-4 shrink-0') ?><span><?= e($flashInfo) ?></span></div>
    <button type="button" @click="open = false" class="opacity-60 hover:opacity-100" aria-label="بستن"><?= icon('x', 'w-4 h-4') ?></button>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
