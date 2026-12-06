<section class="auth-card">
    <h1>تغییر رمز عبور</h1>
    <?= field_error($errors, 'form') ?>
    <form method="post" action="<?= e(url('/account/password')) ?>" class="stack">
        <?= csrf_field() ?>
        <label>رمز عبور فعلی
            <input type="password" name="current_password" required autocomplete="current-password">
            <?= field_error($errors, 'current_password') ?>
        </label>
        <label>رمز عبور جدید (حداقل ۱۰ نویسه)
            <input type="password" name="new_password" required minlength="10" autocomplete="new-password">
            <?= field_error($errors, 'new_password') ?>
        </label>
        <label>تکرار رمز عبور جدید
            <input type="password" name="confirm_password" required minlength="10" autocomplete="new-password">
            <?= field_error($errors, 'confirm_password') ?>
        </label>
        <button class="btn btn-primary" type="submit">ذخیره رمز</button>
    </form>
</section>
