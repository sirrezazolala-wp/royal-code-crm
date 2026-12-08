<div class="page-head">
    <h1>به‌روزرسانی</h1>
    <span class="badge">نسخه <?= fa($current) ?></span>
</div>

<div class="alert alert-danger">
    به‌روزرسانی نسخهٔ ۰.۴.۰ هنوز برای Production تأیید یا منتشر نشده است؛ کلید خصوصی انتشار و آزمون ارتقای واقعی از نسخهٔ ۰.۳.۵ باقی مانده‌اند.
    updater اکنون فقط manifest امضاشده و ZIP منطبق با SHA-256 را می‌پذیرد. تا تنظیم کلید عمومی معتبر و تکمیل آزمون‌ها، از این صفحه برای ارتقای عملیاتی استفاده نکنید.
</div>
<?php if ($settings['public_key'] === ''): ?>
    <div class="alert alert-warning">کلید عمومی ناشر در <code>config/update.php</code> تنظیم نشده است؛ دریافت و نصب بسته تا تنظیم آن غیرفعال می‌ماند.</div>
<?php endif; ?>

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
    <p>manifest با کلید عمومی ناشر بررسی می‌شود و hash بسته تطبیق داده می‌شود؛ پیش از نصب، فایل‌ها دوباره از ZIP تأییدشده استخراج و کنترل می‌شوند. سپس Migrationهای معلق اجرا می‌شوند؛ پیش از Migration از پایگاه داده پشتیبان گرفته می‌شود.</p>
    <form method="post" action="<?= e(url('/update/run')) ?>" class="inline">
        <?= csrf_field() ?>
        <button class="btn btn-primary" type="submit" <?= $hasZip && $settings['public_key'] !== '' ? '' : 'disabled' ?>>بررسی و به‌روزرسانی</button>
    </form>
    <p class="muted">
        دانلود دستی نیز فقط با manifest امضاشده و کلید عمومی تنظیم‌شده پذیرفته می‌شود؛ ZIP دلخواه قابل نصب نیست.
    </p>
</div>

<div class="card">
    <h2>نصب بستهٔ تأییدشده با فایل ZIP</h2>
    <ol>
        <li>
            <?php if ($manifest !== null): ?>
                <a href="<?= e($manifest['zip']) ?>" target="_blank" rel="noopener">بستهٔ نسخهٔ امضاشده را دانلود کن</a>.
            <?php else: ?>
                <a href="<?= e($settings['release_url']) ?>" target="_blank" rel="noopener">صفحهٔ انتشار رسمی را باز کن</a> و ZIP همان نسخه را دریافت کن.
            <?php endif; ?>
            اگر گیت‌هاب رمز خواست، با همان حساب وارد شو.
        </li>
        <li>همان ZIP را انتخاب کن؛ سرور باید manifest امضاشده را دریافت و hash دقیق بسته را تأیید کند.</li>
    </ol>
    <form method="post" action="<?= e(url('/update/upload')) ?>" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <input type="file" name="package" accept=".zip,application/zip" required>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit" <?= $settings['public_key'] !== '' ? '' : 'disabled' ?>>بررسی و نصب</button>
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
    پشتیبان خودکار پایگاه داده هنگام اجرای Migration ذخیره می‌شود و اگر Migration شکست بخورد، بازگردانی خودکار انجام می‌شود. پیش از هر ارتقا همچنان نسخه مستقل و قابل‌بازیابی تهیه کنید؛ راهنما:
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
    <?php if ($databaseBackups === []): ?>
        <p class="muted">هنوز پشتیبان پایگاه داده‌ای ساخته نشده است.</p>
    <?php else: ?>
        <p class="muted">پشتیبان‌های پایگاه داده (فشرده):</p>
        <ul class="list">
            <?php foreach ($databaseBackups as $backup): ?>
                <li><code><?= e($backup) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p class="muted">بازیابی اضطراری از خط فرمان: <code>php bin/update.php restore-db <?= e($databaseBackups[0]) ?></code></p>
    <?php endif; ?>
    <p class="muted">راهنمای کامل: <code>docs/update.md</code></p>
</details>
