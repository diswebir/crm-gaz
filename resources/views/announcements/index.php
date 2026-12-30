<?php
/** @var array $announcements */
/** @var bool $canManage */
/** @var int $currentUserId */
use App\Core\Csrf;
use App\Support\Jalali;
$priorityLabels = \App\Modules\Announcements\AnnouncementsController::PRIORITY_LABELS;
$priorityBadge = ['normal' => 'muted', 'important' => 'warning', 'urgent' => 'unpaid'];
$targetLabels = ['all' => 'همه', 'role' => 'یک نقش', 'users' => 'کاربران منتخب'];
?>
<div class="page-head">
  <h1>اعلان‌ها <span class="muted small">اعلان داخلی — رسید خواندن ثبت می‌شود</span></h1>
  <div class="actions">
    <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('/announcements/create')) ?>">+ اعلان جدید</a><?php endif; ?>
  </div>
</div>

<?php if (!$announcements): ?>
  <div class="card"><p class="muted">هیچ اعلان فعالی وجود ندارد.</p></div>
<?php endif; ?>

<?php foreach ($announcements as $a): $urgent = $a['priority'] === 'urgent'; ?>
  <div class="card" style="margin-bottom:var(--space-3)<?= $urgent ? ';border-color:var(--color-danger);border-width:1.5px' : '' ?>">
    <div class="flex-between" style="gap:var(--space-3);flex-wrap:wrap">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span class="badge badge-<?= e($priorityBadge[$a['priority']] ?? 'muted') ?>"><?= e($priorityLabels[$a['priority']] ?? $a['priority']) ?></span>
        <b><?= e($a['title']) ?></b>
        <span class="muted small">— <?= e($targetLabels[$a['target']] ?? $a['target']) ?><?php if ($a['target'] === 'role' && $a['target_role']): ?> (<?= e($a['target_role']) ?>)<?php endif; ?></span>
      </div>
      <div class="muted small" style="display:flex;align-items:center;gap:10px">
        <span><?= e(fa_date($a['created_at'], 'datetime')) ?> — <?= e($a['author_name']) ?></span>
        <?php if ($canManage): ?>
          <span class="badge badge-active" title="رسید خواندن">👁 <?= fa_digits($a['read_count']) ?> نفر</span>
          <form method="post" action="<?= e(url('/announcements/' . $a['id'] . '/delete')) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-danger btn-sm" type="submit" data-confirm="اعلان حذف شود؟">حذف</button></form>
        <?php endif; ?>
      </div>
    </div>
    <div style="margin-top:10px;line-height:2.1;white-space:pre-line"><?= e($a['body']) ?></div>
    <?php if ($a['expires_at']): ?><div class="muted small" style="margin-top:8px">⏳ اعتبار تا <?= e(Jalali::dateOnly($a['expires_at'])) ?></div><?php endif; ?>
  </div>
<?php endforeach; ?>
