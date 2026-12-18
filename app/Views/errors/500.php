<div class="card text-center">
  <div class="card-body p-8 space-y-4">
    <div class="text-5xl font-bold text-amber-600 num"><?= e(fa($status ?? 500)) ?></div>
    <h1 class="text-lg font-bold text-ink">خطای سرور</h1>
    <p class="text-sm text-ink-muted"><?= e($message ?? 'خطای داخلی سرور رخ داد. لطفاً دوباره تلاش کنید.') ?></p>
    <div class="pt-2">
      <a href="<?= e(url('/')) ?>" class="btn-primary">بازگشت به صفحه اصلی</a>
    </div>
  </div>
</div>
