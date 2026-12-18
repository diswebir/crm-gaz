<div class="card text-center">
  <div class="card-body p-8 space-y-4">
    <div class="text-5xl font-bold text-rose-600 num">۴۰۳</div>
    <h1 class="text-lg font-bold text-ink">عدم دسترسی مجاز</h1>
    <p class="text-sm text-ink-muted"><?= e($message ?? 'شما مجوز دسترسی به این بخش را ندارید.') ?></p>
    <div class="pt-2">
      <a href="<?= e(url('/')) ?>" class="btn-primary">بازگشت به صفحه اصلی</a>
    </div>
  </div>
</div>
