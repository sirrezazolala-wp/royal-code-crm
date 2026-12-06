<section class="auth-card wide">
    <h1>راه‌اندازی اولیه</h1>
    <p class="muted">این صفحه فقط تا ساخت اولین حساب مدیر فعال است. کد راه‌اندازی را از مقدار <code>app.setup_token</code> در فایل <code>config/config.php</code> بردارید.</p>
    <?= field_error($errors, 'form') ?>
    <form method="post" action="<?= e(url('/setup')) ?>" class="stack">
        <?= csrf_field() ?>
        <label>کد راه‌اندازی
            <input type="password" name="setup_token" required autocomplete="off">
        </label>
        <label>نام کاربری مدیر (انگلیسی)
            <input name="username" value="<?= old($form, 'username') ?>" required maxlength="50">
            <?= field_error($errors, 'username') ?>
        </label>
        <label>نام نمایشی
            <input name="display_name" value="<?= old($form, 'display_name') ?>" required maxlength="100">
            <?= field_error($errors, 'display_name') ?>
        </label>
        <label>رمز عبور (حداقل ۱۰ نویسه)
            <input type="password" name="password" required autocomplete="new-password" minlength="10">
            <?= field_error($errors, 'password') ?>
        </label>
        <button class="btn btn-primary" type="submit">ساخت حساب مدیر</button>
    </form>
</section>
