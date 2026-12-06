<div class="page-head">
    <h1>به‌روزرسانی</h1>
    <span class="badge">نسخه <?= fa($current) ?></span>
</div>

<p class="muted">
    کاری که تا حالا می‌کردی — پاک کردن و نصب دوباره — دیگر لازم نیست.
    یکی از دو راه زیر را انتخاب کن؛ هر دو یک کار می‌کنند و داده‌ها دست نمی‌خورند.
</p>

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
    <p>همین دکمه را بزن: نسخه را بررسی می‌کند، بسته را می‌گیرد، فایل‌ها را عوض می‌کند و پایگاه داده را هم به‌روز می‌کند.</p>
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
        <li><strong>نصب</strong> را بزن. بقیه کارها خودکار است.</li>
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
    قبل از هر به‌روزرسانی، از پایگاه داده پشتیبان بگیر. فایل‌ها خودکار پشتیبان می‌شوند، ولی داده‌های مشتریان را
    باید خودت پشتیبان بگیری: <code>docs/backup-restore.md</code>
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
