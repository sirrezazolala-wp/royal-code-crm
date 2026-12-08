<div class="page-head">
    <h1>به‌روزرسانی</h1>
    <span class="badge">نسخه <?= fa($current) ?></span>
</div>

<div class="alert alert-danger">
    به‌روزرسانی فعلی برای Production تأیید نشده است: بسته‌ها امضای دیجیتال یا بررسی hash ندارند و از پایگاه داده پشتیبان خودکار گرفته نمی‌شود.
    شکست Migration ممکن است نیازمند بازیابی دستی باشد. روی هاست عملیاتی از دکمه‌های این صفحه استفاده نکنید.
</div>

<?php if ($manifest !== null && $newer): ?>
    <div class="alert alert-warning">
        نسخه تازه <strong><?= fa($manifest['version']) ?></strong> آماده است.
        <?php if ($manifest['notes'] !== ''): ?> (<?= e($manifest['notes']) ?>)<?php endif; ?>
    </div>
<?php elseif ($manifest !== null): ?>
    <div class="notice">برنامه به‌روز است (نسخه <?= fa($current) ?>).</div>
<?php endif; ?>

<div class="card">
    <h2>راه اول: یک دکمه</h2>
    <p>این دکمه فایل‌ها را از منبع تنظیم‌شده دریافت و Migrationهای معلق را اجرا می‌کند؛ اصالت بسته و پشتیبان پایگاه داده را تضمین نمی‌کند. فقط در محیط آزمایشی از آن استفاده کنید.</p>
    <form method="post" action="<?= e(url('/update/run')) ?>" class="inline">
        <?= csrf_field() ?>
        <button class="btn btn-primary" type="submit" <?= $hasZip ? '' : 'disabled' ?>>بررسی و به‌روزرسانی</button>
    </form>
    <p class="muted">
        اگر هاست اجازه دانلود ندهد یا مخزن خصوصی باشد، این دکمه پیام خطا می‌دهد؛ برو سراغ راه دوم.
    </p>
</div>

<div class="card">
    <h2>راه دوم: با فایل ZIP (اگر راه اول خطا داد)</h2>
    <ol>
        <li>
            <a href="<?= e($settings['zip_url']) ?>" target="_blank" rel="noopener">این فایل را دانلود کن</a>.
            اگر گیت‌هاب رمز خواست، با همان حساب وارد شو.
        </li>
        <li>همان فایل را در کادر زیر انتخاب کن.</li>
        <li><strong>نصب</strong> را فقط در محیط آزمایشی بزن؛ اصالت ZIP به‌صورت رمزنگاری‌شده بررسی نمی‌شود.</li>
    </ol>
    <form method="post" action="<?= e(url('/update/upload')) ?>" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <input type="file" name="package" accept=".zip,application/zip" required>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">نصب</button>
        </div>
    </form>
</div>

<?php if (!$hasZip): ?>
    <div class="alert alert-danger">
        روی این هاست افزونه <code>zip</code> خاموش است، پس هیچ‌کدام از دو راه کار نمی‌کند.
        از پشتیبانی هاست بخواه آن را روشن کند (وگرنه باید با File Manager فایل‌ها را عوض کنی).
    </div>
<?php endif; ?>

<?php if ($pending !== []): ?>
    <div class="card">
        <h2>پایگاه داده هنوز به‌روز نشده است</h2>
        <p>این فایل‌ها هنوز روی پایگاه داده اجرا نشده‌اند:</p>
        <ul class="list">
            <?php foreach ($pending as $name): ?>
                <li><code><?= e($name) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="<?= e(url('/update/database')) ?>" class="inline">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit">اجرای مهاجرت‌ها</button>
        </form>
    </div>
<?php endif; ?>

<div class="alert alert-warning">
    پشتیبان فایل‌ها Migration پایگاه داده را برنمی‌گرداند. پیش از آزمایش از پایگاه داده و فایل‌های برنامه نسخه مستقل بگیرید؛ راهنما:
    <code>docs/backup-restore.md</code>
</div>

<details class="card">
    <summary>جزئیات (لازم نیست بخوانی)</summary>
    <p>
        نسخه فایل‌ها: <code><?= e($current) ?></code><br>
        آخرین بررسی: <?= $manifest === null || $manifest['checked_at'] === '' ? '—' : e(fmt_datetime($manifest['checked_at'])) ?><br>
        فایل نسخه‌ها: <code><?= e($settings['manifest_url']) ?></code>
    </p>
    <?php if ($backups === []): ?>
        <p class="muted">هنوز پشتیبانی از فایل‌ها گرفته نشده است.</p>
    <?php else: ?>
        <p class="muted">پشتیبان فایل‌های قبلی:</p>
        <ul class="list">
            <?php foreach ($backups as $backup): ?>
                <li><code><?= e($backup) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p class="muted">بازگردانی: <code>php bin/update.php restore <?= e($backups[0]) ?></code></p>
    <?php endif; ?>
    <p class="muted">راهنمای کامل: <code>docs/update.md</code></p>
</details>
