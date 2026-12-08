<?php if ($done): ?>
    <p>برنامه آماده استفاده است.</p>
<?php else: ?>
    <p>
        این برنامه قبلاً نصب شده است. نصب دوباره فقط با پایگاه داده خالی و پس از تهیه نسخه پشتیبان انجام شود.
        قفل <code>config/installed.lock</code> را روی پایگاه داده دارای اطلاعات پاک نکنید.
    </p>
<?php endif; ?>
<div class="alert alert-warning">
    <strong>فایل‌های <code>public/install.php</code> و <code>install.php</code> ریشه را از هاست پاک کنید.</strong>
    قفل نصب را نگه دارید؛ هرگز آن را روی پایگاه داده دارای اطلاعات پاک نکنید.
</div>
<?php if (PHP_SAPI === 'cli-server' && !str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/index.php')): ?>
    <div class="alert alert-warning">
        روی سرور داخلی PHP، برنامه را با <code>php -S localhost:8000 server.php</code> اجرا کنید؛ وگرنه
        آدرس‌هایی مثل <code>/login</code> خطای ۴۰۴ می‌دهند.
    </div>
<?php endif; ?>
<div class="card">
    <h2>گام‌های بعدی</h2>
    <ol>
        <li>وارد برنامه شوید و از صفحه <strong>کاربران</strong> یک کارشناس بسازید.</li>
        <li>پشتیبان اولیه بگیرید: <code>docs/backup-restore.md</code></li>
        <li>پس از فعال شدن SSL، بخش «اجبار HTTPS» در <code>public/.htaccess</code> را از حالت توضیح خارج کنید.</li>
    </ol>
</div>
<p><a class="btn btn-primary" href="<?= h($login) ?>">ورود به برنامه</a></p>
