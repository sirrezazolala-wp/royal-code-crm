<div class="page-head">
    <h1>به‌روزرسانی</h1>
    <span class="badge">نسخه <?= fa($current) ?></span>
</div>

<?php if (!$hasZip): ?>
    <div class="alert alert-warning">
        افزونه <code>zip</code> روی این هاست فعال نیست؛ جایگزینی خودکار فایل‌ها ممکن نیست.
        از پشتیبانی هاست بخواهید آن را فعال کند، یا فایل‌ها را با File Manager جایگزین کنید.
    </div>
<?php endif; ?>

<div class="cards">
    <div class="card">
        <div class="stat">
            <span class="stat-label">نسخه فایل‌ها</span>
            <span class="stat-value"><?= fa($current) ?></span>
        </div>
    </div>
    <div class="card">
        <div class="stat">
            <span class="stat-label">نسخه آماده نصب</span>
            <span class="stat-value"><?= $staged === null ? '—' : fa($staged) ?></span>
        </div>
    </div>
    <div class="card">
        <div class="stat">
            <span class="stat-label">مهاجرت در انتظار</span>
            <span class="stat-value"><?= fa((string) count($pending)) ?></span>
        </div>
    </div>
    <div class="card">
        <div class="stat">
            <span class="stat-label">آخرین بررسی</span>
            <span class="stat-value" style="font-size:16px">
                <?= $manifest === null || $manifest['checked_at'] === '' ? '—' : e(fmt_datetime($manifest['checked_at'])) ?>
            </span>
        </div>
    </div>
</div>

<?php if ($pending !== []): ?>
    <div class="card">
        <h2>مهاجرت‌های در انتظار پایگاه داده</h2>
        <div class="alert alert-warning">
            تا اجرای این مهاجرت‌ها، برنامه و پایگاه داده هم‌سطح نیستند. پیش از اجرا از پایگاه داده پشتیبان بگیرید.
        </div>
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

<?php if ($staged !== null): ?>
    <div class="card">
        <h2>نسخه <?= fa($staged) ?> آماده نصب است</h2>
        <?php if ($manifest !== null && $manifest['notes'] !== ''): ?>
            <p class="muted"><?= e($manifest['notes']) ?></p>
        <?php endif; ?>
        <p>
            با دکمه زیر فایل‌های برنامه جایگزین می‌شوند. فایل <code>config/config.php</code> و پوشه
            <code>storage</code> دست نمی‌خورند و از فایل‌های فعلی پشتیبان گرفته می‌شود.
            داده‌های مشتریان هم دست نمی‌خورند؛ فقط مهاجرت‌های جدید روی پایگاه داده اجرا می‌شوند.
        </p>
        <p class="muted">قبل از این کار از پایگاه داده پشتیبان بگیرید: <code>docs/backup-restore.md</code></p>
        <div class="actions">
            <form method="post" action="<?= e(url('/update/apply')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">جایگزینی فایل‌ها</button>
            </form>
            <form method="post" action="<?= e(url('/update/discard')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn" type="submit">انصراف</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <h2>بررسی نسخه جدید</h2>
    <?php if ($manifest === null): ?>
        <p class="muted">هنوز بررسی نشده است.</p>
    <?php else: ?>
        <p>
            آخرین نسخه بررسی‌شده: <strong><?= fa($manifest['version']) ?></strong>
            <?php if ($manifest['released'] !== ''): ?>
                <span class="muted">(<?= e($manifest['released']) ?>)</span>
            <?php endif; ?>
            <?php if ($newer): ?>
                <span class="badge">تازه‌تر از نسخه فعلی</span>
            <?php endif; ?>
        </p>
        <?php if ($manifest['notes'] !== ''): ?>
            <p class="muted"><?= e($manifest['notes']) ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <div class="actions">
        <form method="post" action="<?= e(url('/update/check')) ?>" class="inline">
            <?= csrf_field() ?>
            <button class="btn" type="submit">بررسی به‌روزرسانی</button>
        </form>
        <?php if ($canDownload): ?>
            <form method="post" action="<?= e(url('/update/fetch')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="btn" type="submit">
                    <?= $newer
                        ? 'دانلود و آماده‌سازی نسخه ' . fa($manifest['version'])
                        : 'دانلود دوباره نسخه ' . fa($manifest['version']) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
    <p class="muted">
        فایل نسخه‌ها: <code><?= e($settings['manifest_url']) ?></code>
        (در <code>config/update.php</code> تغییر می‌کند)
    </p>
</div>

<div class="card">
    <h2>بارگذاری فایل ZIP</h2>
    <p class="muted">
        اگر دانلود خودکار ممکن نیست (مثلاً مخزن خصوصی است)، در گیت‌هاب
        <strong>Code → Download ZIP</strong> را بزنید و همان فایل را اینجا بفرستید.
        همین فایل را می‌توانید به کسی بدهید که پنل را اداره می‌کند.
    </p>
    <form method="post" action="<?= e(url('/update/upload')) ?>" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <label>فایل بسته (ZIP)
            <input type="file" name="package" accept=".zip,application/zip" required>
        </label>
        <div class="form-actions">
            <button class="btn" type="submit">بارگذاری و آماده‌سازی</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>پشتیبان فایل‌ها</h2>
    <?php if ($backups === []): ?>
        <p class="muted">هنوز پشتیبانی ساخته نشده است.</p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($backups as $backup): ?>
                <li><code><?= e($backup) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p class="muted">
            بازگردانی از ترمینال: <code>php bin/update.php restore <?= e($backups[0]) ?></code>
        </p>
    <?php endif; ?>
    <p class="muted">
        هر به‌روزرسانی، فایل‌های قبلی را در <code>storage/backups/files-…</code> نگه می‌دارد.
        راهنمای کامل: <code>docs/update.md</code>
    </p>
</div>
