<?php
/** @var array $methods */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>روش‌های ارسال</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/settings')) ?>">بازگشت به تنظیمات</a></div>
</div>

<div class="card" style="max-width:860px;margin-bottom:var(--space-4)">
  <h2 class="card-title">افزودن روش جدید</h2>
  <form method="post" action="<?= e(url('/settings/shipping')) ?>" class="filters" style="margin-bottom:0">
    <?= Csrf::field() ?>
    <label class="field" style="flex:2"><span>نام روش</span><input class="input" name="name" required placeholder="مثال: پیک موتوری درون‌شهری"></label>
    <label class="field"><span>هزینه (تومان)</span><input class="input" name="fee" inputmode="numeric" value="0" dir="ltr" style="text-align:left"></label>
    <label class="field" style="max-width:110px"><span>ترتیب نمایش</span><input class="input" type="number" name="sort_order" value="0" dir="ltr" style="text-align:left"></label>
    <div class="field"><span>&nbsp;</span><button class="btn btn-primary" type="submit">افزودن</button></div>
  </form>
</div>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>نام</th><th>هزینه (تومان)</th><th>ترتیب</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($methods as $m): $fid = 'ship-' . (int)$m['id']; ?>
        <tr>
          <td><input class="input" form="<?= $fid ?>" name="name" value="<?= e($m['name']) ?>" required></td>
          <td><input class="input" form="<?= $fid ?>" name="fee" inputmode="numeric" value="<?= e((string)(int)$m['fee']) ?>" dir="ltr" style="text-align:left;width:130px"></td>
          <td><input class="input" form="<?= $fid ?>" type="number" name="sort_order" value="<?= (int)$m['sort_order'] ?>" dir="ltr" style="text-align:left;width:80px"></td>
          <td><?= (int)$m['is_active'] === 1 ? '<span class="badge badge-active">فعال</span>' : '<span class="badge badge-inactive">غیرفعال</span>' ?></td>
          <td class="actions-cell">
            <form id="<?= $fid ?>" method="post" action="<?= e(url('/settings/shipping/' . $m['id'])) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">ذخیره</button></form>
            <form method="post" action="<?= e(url('/settings/shipping/' . $m['id'] . '/toggle')) ?>" style="display:inline"><?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= (int)$m['is_active'] === 1 ? 'غیرفعال' : 'فعال' ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$methods): ?><tr class="empty-row"><td colspan="5">روش ارسالی تعریف نشده است.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
