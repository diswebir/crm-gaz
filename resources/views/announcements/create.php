<?php
/** @var array $users */
/** @var array $roles */
use App\Core\Csrf;
?>
<div class="page-head">
  <h1>اعلان جدید</h1>
  <div class="actions"><a class="btn btn-ghost" href="<?= e(url('/announcements')) ?>">بازگشت به اعلان‌ها</a></div>
</div>

<form method="post" action="<?= e(url('/announcements')) ?>">
  <?= Csrf::field() ?>
  <div class="card" style="margin-bottom:var(--space-4)">
    <h2 class="card-title">متن اعلان</h2>
    <div class="form-grid">
      <div class="field span-2">
        <label for="title">عنوان</label>
        <input class="input" type="text" name="title" id="title" maxlength="200" required placeholder="مثال: تغییر در ساعات کاری شنبه‌ها">
      </div>
      <div class="field span-2">
        <label for="body">متن</label>
        <textarea class="input" name="body" id="body" rows="5" required placeholder="متن کامل اعلان را بنویسید…"></textarea>
      </div>
      <div class="field">
        <label for="priority">اولویت</label>
        <select class="input" name="priority" id="priority">
          <option value="normal">عادی</option>
          <option value="important">مهم</option>
          <option value="urgent">فوری</option>
        </select>
      </div>
      <div class="field">
        <label for="expires_at">انقضا (جلالی — اختیاری)</label>
        <input class="input" type="text" name="expires_at" id="expires_at" dir="ltr" style="text-align:left" placeholder="1404/12/29">
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:var(--space-4)">
    <h2 class="card-title">مخاطبان</h2>
    <div class="form-grid">
      <div class="field">
        <label for="target">چه کسانی ببینند؟</label>
        <select class="input" name="target" id="target" onchange="document.getElementById('target-role-wrap').style.display=this.value==='role'?'block':'none';document.getElementById('target-users-wrap').style.display=this.value==='users'?'block':'none'">
          <option value="all">همهٔ کاربران</option>
          <option value="role">یک نقش خاص</option>
          <option value="users">کاربران منتخب</option>
        </select>
      </div>
      <div class="field" id="target-role-wrap" style="display:none">
        <label for="target_role">نقش</label>
        <select class="input" name="target_role" id="target_role">
          <?php foreach ($roles as $r): ?><option value="<?= e($r['name']) ?>"><?= e($r['label_fa']) ?></option><?php endforeach; ?>
        </select>
      </div>
    </div>
    <div id="target-users-wrap" style="display:none;margin-top:10px">
      <div class="muted small" style="margin-bottom:6px">کاربران منتخب (انتخاب چندتایی با Ctrl/⌘)</div>
      <select class="input" name="target_user_ids[]" id="target_user_ids" multiple size="8" style="min-width:280px">
        <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?> — <?= e($u['role_label']) ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>

  <button class="btn btn-primary" type="submit">📢 انتشار اعلان</button>
</form>
