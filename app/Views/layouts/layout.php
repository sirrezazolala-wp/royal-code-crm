<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#1d4ed8">
    <title>CRM رویال‌کد</title>
    <link rel="preload" href="<?= e(asset('/assets/fonts/IRANSansXFaNum-Regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('/assets/app.css')) ?>">
</head>
<body>
<?php if ($user !== null): ?>
    <header class="topbar">
        <a class="brand" href="<?= e(url('/')) ?>">رویال‌کد</a>
        <nav class="nav">
            <a href="<?= e(url('/')) ?>">داشبورد</a>
            <a href="<?= e(url('/leads')) ?>">مشتریان</a>
            <a href="<?= e(url('/leads/new')) ?>">ثبت مشتری</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a href="<?= e(url('/users')) ?>">کاربران</a>
                <a href="<?= e(url('/calendar')) ?>">تعطیلات</a>
                <a href="<?= e(url('/update')) ?>">به‌روزرسانی</a>
                <a href="<?= e(url('/export/leads.csv')) ?>">خروجی CSV</a>
            <?php endif; ?>
            <a href="<?= e(url('/account/password')) ?>"><?= e($user['display_name']) ?></a>
            <form method="post" action="<?= e(url('/logout')) ?>" class="inline">
                <?= csrf_field() ?>
                <button class="link" type="submit">خروج</button>
            </form>
        </nav>
    </header>
<?php endif; ?>
<main class="container">
    <?php foreach ($flashes as $flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
