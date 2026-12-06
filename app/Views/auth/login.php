<section class="auth-card">
    <h1>ورود به CRM رویال‌کد</h1>
    <form method="post" action="<?= e(url('/login')) ?>" class="stack">
        <?= csrf_field() ?>
        <label>نام کاربری
            <input name="username" autocomplete="username" required maxlength="50" autofocus>
        </label>
        <label>رمز عبور
            <input type="password" name="password" autocomplete="current-password" required maxlength="200">
        </label>
        <button class="btn btn-primary" type="submit">ورود</button>
    </form>
</section>
