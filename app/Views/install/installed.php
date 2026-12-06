<?php if ($done): ?>
    <p>برنامه آماده استفاده است.</p>
<?php else: ?>
    <p>
        این برنامه قبلاً نصب شده است. برای نصب دوباره، پایگاه داده تازه بسازید و فایل
        <code>config/installed.lock</code> را پاک کنید.
    </p>
<?php endif; ?>
<div class="alert alert-warning">
    <strong>فایل <code>public/install.php</code> را از هاست پاک کنید.</strong>
    تا وقتی این فایل هست، آدرسش برای همه باز است؛ هرچند نصب دوباره از آن ممکن نیست.
</div>
<div class="card">
    <h2>گام‌های بعدی</h2>
    <ol>
        <li>وارد برنامه شوید و از صفحه <strong>کاربران</strong> یک کارشناس بسازید.</li>
        <li>پشتیبان اولیه بگیرید: <code>docs/backup-restore.md</code></li>
        <li>پس از فعال شدن SSL، بخش «اجبار HTTPS» در <code>public/.htaccess</code> را از حالت توضیح خارج کنید.</li>
    </ol>
</div>
<p><a class="btn btn-primary" href="<?= h($login) ?>">ورود به برنامه</a></p>
