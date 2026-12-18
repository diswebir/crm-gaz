<div class="card text-center">
  <div class="card-body p-8 space-y-4">
    <div class="text-5xl font-bold text-primary num">۴۰۴</div>
    <h1 class="text-lg font-bold text-ink">صفحه یافت نشد</h1>
    <p class="text-sm text-ink-muted"><?= e($message ?? 'صفحه یا مورد درخواستی یافت نشد یا به آن دسترسی ندارید.') ?></p>
    <div class="pt-2">
      <a href="<?= e(url('/')) ?>" class="btn-primary">بازگشت به صفحه اصلی</a>
    </div>
  </div>
</div>
