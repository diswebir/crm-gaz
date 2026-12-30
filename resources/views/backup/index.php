<div class="page-head">
  <h1>بکاپ دیتابیس</h1>
</div>

<div class="card" style="max-width:720px">
  <h2 class="card-title">دریافت خروجی کامل SQL</h2>
  <p class="muted" style="line-height:2">یک فایل <code dir="ltr">.sql</code> شامل ساختار و دادهٔ همهٔ جدول‌ها دانلود می‌شود — مناسب برای نگهداری محلی، انتقال به هاست دیگر، یا بازیابی از طریق phpMyAdmin میزبان.</p>
  <ul class="muted" style="line-height:2.1;font-size:.88rem;padding-inline-start:18px">
    <li>فایل شامل <b>رمزهای عبور هش‌شده</b> و داده‌های مشتریان است؛ آن را در جای امن نگه دارید.</li>
    <li>بازیابی: در cPanel → <b>phpMyAdmin</b> → Import → انتخاب فایل.</li>
    <li>هر بار دانلود بکاپ در «لاگ ممیزی» ثبت می‌شود.</li>
  </ul>
  <a class="btn btn-primary" href="<?= e(url('/backup/download')) ?>" data-confirm="دانلود بکاپ کامل دیتابیس؟">⬇ دانلود فایل بکاپ</a>
</div>
