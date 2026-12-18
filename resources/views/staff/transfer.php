<?php
/** @var array $sources */
/** @var array $customers */
/** @var array $targets */
/** @var int $sourceId */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>انتقال مشتری بین فروشندگان</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">بازگشت</a></div>
</div>

<div class="card" style="max-width:860px">
  <h2 class="card-title">۱) انتخاب فروشندهٔ مبدأ</h2>
  <form method="get" action="<?= e(url('/staff/transfer')) ?>" class="filters" style="margin-bottom:0">
    <label class="field"><span>فروشنده</span>
      <select class="input" name="source_id">
        <option value="0">— انتخاب کنید —</option>
        <?php foreach ($sources as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sourceId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <div class="field"><span>&nbsp;</span><button class="btn btn-ghost" type="submit">نمایش مشتریان</button></div>
  </form>

  <?php if ($sourceId > 0): ?>
  <h2 class="card-title" style="margin-top:var(--space-4)">۲) انتخاب مشتریان و مقصد</h2>
  <form method="post" action="<?= e(url('/staff/transfer')) ?>">
    <?= Csrf::field() ?>
    <div class="table-wrap" style="max-height:340px;overflow-y:auto">
      <table class="table">
        <thead><tr><th style="width:44px"><input type="checkbox" class="check-all" data-target="customer_ids[]" aria-label="انتخاب همه"></th><th>نام</th><th>موبایل</th><th>کانال</th></tr></thead>
        <tbody>
          <?php if (!$customers): ?><tr class="empty-row"><td colspan="4">این فروشنده مشتری ندارد.</td></tr><?php endif; ?>
          <?php foreach ($customers as $c): ?>
            <tr>
              <td><input type="checkbox" name="customer_ids[]" value="<?= (int)$c['id'] ?>" aria-label="انتخاب <?= e($c['full_name']) ?>"></td>
              <td><?= e($c['full_name']) ?></td>
              <td dir="ltr"><?= e($c['phone']) ?></td>
              <td><?= e(['in_person' => 'حضوری', 'online' => 'اینترنتی', 'b2b' => 'سازمانی'][$c['channel']] ?? $c['channel']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="field" style="margin-top:12px;max-width:320px">
      <label for="target_id">فروشندهٔ مقصد</label>
      <select class="input" name="target_id" id="target_id" required>
        <option value="0">— انتخاب کنید —</option>
        <?php foreach ($targets as $t): ?><?php if ((int)$t['id'] === $sourceId) { continue; } ?><option value="<?= (int)$t['id'] ?>"><?= e($t['full_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit" data-confirm="مشتریان انتخاب‌شده به فروشندهٔ مقصد منتقل شوند؟">انتقال</button>
    </div>
  </form>
  <?php endif; ?>
</div>
