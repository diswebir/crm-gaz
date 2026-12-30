<?php
/** @var array $staff */
/** @var array $customers */
/** @var array $targets */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>غیرفعال‌سازی ایمن <span class="muted small">— <?= e($staff['full_name']) ?></span></h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">بازگشت</a></div>
</div>

<div class="card" style="max-width:860px">
  <div class="alert alert-error" style="margin-bottom:14px">این کارمند غیرفعال و حذف نرم می‌شود. تمام مشتریان او بین فروشندگان انتخابی شما به‌صورت گردشی (round-robin) تقسیم می‌شوند. فاکتورها و تعامل‌های تاریخی دست‌نخورده می‌مانند.</div>
  <p class="muted small">مشتریان اختصاص‌داده‌شده (<?= fa_digits(count($customers)) ?> نفر) به مقصد ارسال می‌شوند:</p>
  <ul style="columns:2;gap:18px;padding-inline-start:18px;line-height:2.1">
    <?php foreach ($customers as $c): ?><li><?= e($c['full_name']) ?> — <span class="muted" dir="ltr"><?= e($c['phone']) ?></span></li><?php endforeach; ?>
    <?php if (!$customers): ?><li class="muted">مشتری‌ای اختصاص داده نشده است.</li><?php endif; ?>
  </ul>

  <form method="post" action="<?= e(url('/staff/' . $staff['id'] . '/reassign')) ?>">
    <?= Csrf::field() ?>
    <fieldset style="border:1px solid var(--color-border);border-radius:10px;padding:12px">
      <legend class="small" style="font-weight:700">فروشندگان مقصد</legend>
      <?php foreach ($targets as $t): ?>
        <label class="checkbox-row" style="padding:4px 0"><input type="checkbox" name="targets[]" value="<?= (int)$t['id'] ?>"> <?= e($t['full_name']) ?></label>
      <?php endforeach; ?>
      <?php if (!$targets): ?><p class="muted small">فروشندهٔ فعالی برای مقصد وجود ندارد؛ ابتدا کارمند دیگری فعال کنید.</p><?php endif; ?>
    </fieldset>
    <div class="form-actions">
      <button class="btn btn-danger" type="submit" data-confirm="غیرفعال‌سازی انجام شود؟ این عمل حساب را می‌بندد و مشتریان توزیع می‌شوند.">غیرفعال‌سازی و تخصیص مجدد</button>
      <a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">انصراف</a>
    </div>
  </form>
</div>
