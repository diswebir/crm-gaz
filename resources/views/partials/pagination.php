<?php
/**
 * Pagination partial.
 * @var string $base  path, e.g. '/customers'
 * @var int    $page current page (1-based)
 * @var int    $pages total pages
 * @var array  $query extra query params to preserve (filters), page excluded
 */
$query = $query ?? [];
$pages = max(1, (int)$pages);
if ($pages <= 1) {
    return;
}
$page = max(1, min((int)$page, $pages));
$qs = static function (int $p) use ($query): string {
    $params = array_filter($query, static fn($v) => $v !== '' && $v !== null);
    $params['page'] = $p;
    return '?' . http_build_query($params);
};
?>
<nav class="pagination" aria-label="صفحه‌بندی">
  <?php if ($page > 1): ?><a href="<?= e(url($base . $qs($page - 1))) ?>" aria-label="صفحه قبل">→ قبلی</a><?php else: ?><span class="disabled">→ قبلی</span><?php endif; ?>
  <?php
  $start = max(1, $page - 2);
  $end = min($pages, $page + 2);
  if ($start > 1) { echo '<span class="muted small" style="align-self:center">…</span>'; }
  for ($i = $start; $i <= $end; $i++): ?>
    <?php if ($i === $page): ?><span class="current" aria-current="page"><?= fa_digits($i) ?></span><?php else: ?><a href="<?= e(url($base . $qs($i))) ?>"><?= fa_digits($i) ?></a><?php endif; ?>
  <?php endfor;
  if ($end < $pages) { echo '<span class="muted small" style="align-self:center">…</span>'; } ?>
  <?php if ($page < $pages): ?><a href="<?= e(url($base . $qs($page + 1))) ?>" aria-label="صفحه بعد">بعدی ←</a><?php else: ?><span class="disabled">بعدی ←</span><?php endif; ?>
</nav>
