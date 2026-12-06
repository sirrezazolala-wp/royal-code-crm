<div class="notice">تنظیمات پایگاه داده ذخیره شد. اکنون اولین حساب مدیر را بسازید؛ بدون آن ورود ممکن نیست.</div>
<?php if ($fatal !== null): ?>
    <div class="alert alert-danger"><?= h($fatal) ?></div>
<?php endif; ?>
<form method="post" class="stack">
    <?= ins_csrf_field() ?>
    <input type="hidden" name="step" value="admin">
    <label>نام کاربری مدیر (انگلیسی)
        <input name="username" value="<?= h($values['username']) ?>" required maxlength="50" dir="ltr" autocomplete="off">
        <?= ins_error($errors, 'username') ?>
    </label>
    <label>نام نمایشی
        <input name="display_name" value="<?= h($values['display_name']) ?>" required maxlength="100">
        <?= ins_error($errors, 'display_name') ?>
    </label>
    <label>رمز عبور (حداقل ۱۰ نویسه)
        <input type="password" name="password" required minlength="10" autocomplete="new-password">
        <?= ins_error($errors, 'password') ?>
    </label>
    <label>تکرار رمز عبور
        <input type="password" name="confirm_password" required minlength="10" autocomplete="new-password">
        <?= ins_error($errors, 'confirm_password') ?>
    </label>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit">پایان نصب</button>
    </div>
</form>
<p class="muted">جداول ساخته می‌شوند و بعد این حساب ذخیره می‌شود. اگر خطایی رخ دهد، همین صفحه دوباره نشان داده می‌شود.</p>
