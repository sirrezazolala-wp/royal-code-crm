<div class="page-head">
    <h1>به‌روزرسانی</h1>
    <span class="badge">نسخه <?= fa($current) ?></span>
</div>

<div class="alert alert-warning">
    نسخهٔ ۰.۴.۰ یک پیش‌انتشار آزمایشی و غیر Production است. از آن فقط روی کپی staging استفاده کنید؛ روی CRM عملیاتی نصب نکنید.
</div>

<?php if (!$settings['auto_updates_enabled']): ?>
    <div class="notice">
        به‌روزرسانی خودکار و بارگذاری ZIP از این پنل غیرفعال است. نصب دستی فقط برای staging است؛ <a href="https://github.com/sirrezazolala-wp/royal-code-crm/releases/tag/v0.4.0" target="_blank" rel="noopener">Pre-release نسخهٔ 0.4.0</a> دارای SHA-256 است، نه امضای ناشر و نه تضمین در برابر دستکاری حساب GitHub.
    </div>
<?php else: ?>
    <?php if ($manifest !== null && $newer): ?>
        <div class="alert alert-warning">
            نسخه تازه <strong><?= fa($manifest['version']) ?></strong> آماده است.
            <?php if ($manifest['notes'] !== ''): ?> (<?= e($manifest['notes']) ?>)<?php endif; ?>
        </div>
    <?php elseif ($manifest !== null): ?>
        <div class="notice">برنامه به‌روز است (نسخه <?= fa($current) ?>).</div>
    <?php endif; ?>

    <div class="card">
        <h2>به‌روزرسانی امضاشده</h2>
        <p>در پیش‌انتشار دستی 0.4.0 این بخش غیرفعال است؛ فعال‌سازی آن فقط در انتشار Production بازبینی‌شده، پس از آماده‌سازی روش تأیید بسته‌ها ممکن می‌شود.</p>
        <form method="post" action="<?= e(url('/update/run')) ?>" class="inline">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit" <?= $hasZip ? '' : 'disabled' ?>>بررسی و به‌روزرسانی</button>
        </form>
    </div>

    <div class="card">
        <h2>نصب بستهٔ امضاشده</h2>
        <ol>
            <li><a href="<?= e($settings['release_url']) ?>" target="_blank" rel="noopener">صفحهٔ انتشار رسمی</a> را باز کنید و ZIP همان manifest امضاشده را بگیرید.</li>
            <li>ZIP را انتخاب کنید؛ سرور امضا و SHA-256 را بررسی می‌کند.</li>
        </ol>
        <form method="post" action="<?= e(url('/update/upload')) ?>" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <input type="file" name="package" accept=".zip,application/zip" required>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" <?= $hasZip ? '' : 'disabled' ?>>بررسی و نصب</button>
            </div>
        </form>
    </div>

    <?php if (!$hasZip): ?>
        <div class="alert alert-danger">افزونهٔ <code>zip</code> روی این PHP فعال نیست؛ پشتیبانی هاست باید آن را فعال کند.</div>
    <?php endif; ?>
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
