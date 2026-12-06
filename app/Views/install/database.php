<?php if ($fatal !== null): ?>
    <div class="alert alert-danger"><?= h($fatal) ?></div>
<?php endif; ?>
<?php if ($dbError !== null): ?>
    <div class="alert alert-danger">
        اتصال به پایگاه داده برقرار نشد. پیام سرور:
        <p class="notice"><code><?= h($dbError) ?></code></p>
    </div>
<?php endif; ?>
<?php if ($repair): ?>
    <div class="alert alert-warning">
        تنظیمات فعلی <code>config/config.php</code> به پایگاه داده وصل نشد. تنظیمات را اصلاح کنید؛ فایل بازنویسی می‌شود.
    </div>
<?php endif; ?>
<p class="muted">
    اطلاعات پایگاه داده را از سی‌پنل (بخش MySQL® Databases) بردارید.
    نام پایگاه داده و کاربر معمولاً پیشوند نام حساب را دارند.
</p>
<form method="post" class="stack">
    <?= ins_csrf_field() ?>
    <input type="hidden" name="step" value="db">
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
            <span class="muted">در <code>config/config.php</code> ذخیره می‌شود. اگر رمزی ندارد خالی بگذارید.</span>
        </label>
        <label class="full">آدرس پایه
            <input name="base_path" value="<?= h($values['base_path']) ?>" maxlength="120" dir="ltr">
            <span class="muted">روی دامنه اصلی خالی بماند؛ اگر برنامه در زیرپوشه است مثلاً /crm</span>
            <?= ins_error($errors, 'base_path') ?>
        </label>
    </div>
    <label class="check">
        <input type="checkbox" name="create_database" value="1" <?= $values['create_database'] === '1' ? 'checked' : '' ?>>
        ساخت پایگاه داده اگر وجود ندارد (روی سی‌پنل معمولاً مجاز نیست)
    </label>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit">آزمایش اتصال و ذخیره</button>
    </div>
</form>
<p class="muted">تنظیمات در <code>config/config.php</code> ذخیره می‌شود؛ این فایل در گیت قرار نمی‌گیرد.</p>
