<div class="page-head">
    <h1>کاربران</h1>
</div>

<section class="card">
    <h2>کاربر جدید</h2>
    <form method="post" action="<?= e(url('/users')) ?>" class="form-grid">
        <?= csrf_field() ?>
        <?= field_error($errors, 'form') ?>
        <label>نام کاربری (انگلیسی)
            <input name="username" value="<?= old($form, 'username') ?>" required maxlength="50">
            <?= field_error($errors, 'username') ?>
        </label>
        <label>نام نمایشی
            <input name="display_name" value="<?= old($form, 'display_name') ?>" required maxlength="100">
            <?= field_error($errors, 'display_name') ?>
        </label>
        <label>نقش
            <select name="role">
                <option value="member" <?= sel($form, 'role', 'member') ?>>کارشناس</option>
                <option value="admin" <?= sel($form, 'role', 'admin') ?>>مدیر</option>
            </select>
            <?= field_error($errors, 'role') ?>
        </label>
        <label>رمز عبور اولیه (حداقل ۱۰ نویسه)
            <input type="password" name="password" required minlength="10" autocomplete="new-password">
            <?= field_error($errors, 'password') ?>
        </label>
        <div class="form-actions full">
            <button class="btn btn-primary" type="submit">ساخت کاربر</button>
        </div>
    </form>
</section>

<section class="card">
    <h2>فهرست کاربران</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>نام</th>
                <th>نام کاربری</th>
                <th>نقش</th>
                <th>وضعیت</th>
                <th>آخرین ورود</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $row): ?>
                <tr>
                    <td><?= e($row['display_name']) ?></td>
                    <td dir="ltr"><?= e($row['username']) ?></td>
                    <td><?= $row['role'] === 'admin' ? 'مدیر' : 'کارشناس' ?></td>
                    <td><?= (int) $row['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?></td>
                    <td><?= fmt_datetime($row['last_login_at']) ?></td>
                    <td>
                        <form method="post" action="<?= e(url('/users/' . $row['id'] . '/toggle')) ?>" class="inline">
                            <?= csrf_field() ?>
                            <button class="btn btn-small" type="submit">
                                <?= (int) $row['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
