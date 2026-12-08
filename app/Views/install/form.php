<?php if ($resume): ?>
    <div class="alert alert-warning">
        تنظیمات پایگاه داده ذخیره شده است و نصب از همین‌جا ادامه می‌یابد.
        اگر پایگاه داده را عوض کرده‌اید، مقادیر را اصلاح کنید.
    </div>
<?php endif; ?>
<?php if ($fatal !== null): ?>
    <div class="alert alert-danger"><?= h($fatal) ?></div>
<?php endif; ?>
<?php if ($dbError !== null): ?>
    <div class="alert alert-danger"><?= h($dbError) ?></div>
<?php endif; ?>
<p class="muted">
    یک فرم، یک دکمه: اطلاعات پایگاه داده و حساب مدیر را پر کنید.
    تنظیمات، جداول و اولین مدیر خودکار ساخته می‌شوند.
</p>
<form method="post" class="stack">
    <?= ins_csrf_field() ?>

    <label>کلید یک‌بارمصرف نصب
        <input type="password" name="install_key" required autocomplete="off" dir="ltr">
        <?= ins_error($errors, 'install_key') ?>
    </label>

    <h2>اطلاعات پایگاه داده</h2>
    <p class="muted">
        از سی‌پنل، بخش MySQL® Databases. نام پایگاه داده و کاربر معمولاً پیشوند نام حساب را دارند.
        اگر پایگاه داده را از قبل ساخته‌اید، فقط همان را وارد کنید.
    </p>
    <div class="form-grid">
        <label>میزبان
            <input name="db_host" value="<?= h($values['db_host']) ?>" required maxlength="255" dir="ltr">
            <?= ins_error($errors, 'db_host') ?>
        </label>
        <label>پورت
            <input name="db_port" value="<?= h($values['db_port']) ?>" inputmode="numeric" maxlength="5" dir="ltr">
            <?= ins_error($errors, 'db_port') ?>
        </label>
        <label>نام پایگاه داده
            <input name="db_name" value="<?= h($values['db_name']) ?>" required maxlength="64" dir="ltr">
            <?= ins_error($errors, 'db_name') ?>
        </label>
        <label>کاربر پایگاه داده
            <input name="db_user" value="<?= h($values['db_user']) ?>" required maxlength="64" dir="ltr">
            <?= ins_error($errors, 'db_user') ?>
        </label>
        <label class="full">رمز پایگاه داده
            <input type="password" name="db_password" autocomplete="new-password" dir="ltr">
            <span class="muted">
                اگر رمزی ندارد خالی بگذارید. در ادامه نصب، خالی گذاشتن یعنی رمز ذخیره‌شده حفظ شود.
            </span>
        </label>
    </div>
    <label class="check">
        <input type="checkbox" name="create_database" value="1" <?= $values['create_database'] === '1' ? 'checked' : '' ?>>
        پایگاه داده ساخته شود اگر وجود ندارد (روی سی‌پنل معمولاً مجاز نیست)
    </label>

    <h2>حساب مدیر</h2>
    <p class="muted">بدون این حساب ورود ممکن نیست. هیچ رمز پیش‌فرضی وجود ندارد.</p>
    <div class="form-grid">
        <label>نام کاربری (انگلیسی)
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
    </div>

    <details>
        <summary>تنظیمات پیشرفته</summary>
        <label>آدرس پایه
            <input name="base_path" value="<?= h($values['base_path']) ?>" maxlength="120" dir="ltr">
            <span class="muted">
                اگر برنامه روی دامنه اصلی است خالی بگذارید؛ اگر در زیرپوشه است مثلاً /crm.
                خودکار پر شده است و معمولاً نیازی به تغییر ندارد.
            </span>
            <?= ins_error($errors, 'base_path') ?>
        </label>
    </details>

    <div class="form-actions">
        <button class="btn btn-primary" type="submit" <?= $canSubmit ? '' : 'disabled' ?>>نصب کن</button>
    </div>
    <?= ins_error($errors, 'form') ?>
</form>
<p class="muted">
    کلید نصب پس از نصب موفق حذف می‌شود. پس از پایان، فایل <code>public/install.php</code> را هم پاک کنید.
</p>
