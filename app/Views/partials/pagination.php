<?php
$page = (int) ($pagination['page'] ?? 1);
$lastPage = (int) ($pagination['last_page'] ?? 1);
$total = (int) ($pagination['total'] ?? 0);
$baseUrl = (string) ($pagination['base_url'] ?? '');
$queryParams = (array) ($pagination['query'] ?? []);

if ($lastPage <= 1) {
    return;
}

$buildPageUrl = static function (int $target) use ($baseUrl, $queryParams): string {
    $params = $queryParams;
    $params['page'] = $target;
    return $baseUrl . '?' . http_build_query($params);
};
?>
<div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-t border-line text-xs text-ink-muted">
  <div class="num">
    نمایش صفحه <strong class="text-ink"><?= e(fa($page)) ?></strong> از <strong class="text-ink"><?= e(fa($lastPage)) ?></strong>
    (مجموع <strong class="text-ink"><?= e(fa($total)) ?></strong> مورد)
  </div>
  <nav class="flex items-center gap-1" aria-label="صفحه‌بندی">
    <?php if ($page > 1): ?>
      <a href="<?= e($buildPageUrl($page - 1)) ?>" class="btn-secondary btn-sm">قبلی</a>
    <?php endif; ?>
    <?php
    $start = max(1, $page - 2);
    $end = min($lastPage, $page + 2);
    for ($p = $start; $p <= $end; $p++):
    ?>
      <a href="<?= e($buildPageUrl($p)) ?>" class="<?= $p === $page ? 'btn-primary btn-sm' : 'btn-ghost btn-sm' ?> num">
        <?= e(fa($p)) ?>
      </a>
    <?php endfor; ?>
    <?php if ($page < $lastPage): ?>
      <a href="<?= e($buildPageUrl($page + 1)) ?>" class="btn-secondary btn-sm">بعدی</a>
    <?php endif; ?>
  </nav>
</div>
