<?php if ($local): ?>
    <div class="alert alert-warning">روی سرور داخلی PHP (لوکال) کلید نصب لازم نیست.</div>
<?php elseif (!$keyExists): ?>
    <div class="alert alert-warning">
        پیش از نصب، فایل کلید را بسازید تا فقط شما بتوانید برنامه را نصب کنید.
    </div>
    <div class="card">
        <h2>ساخت فایل <code>config/install.key</code></h2>
        <ol>
            <li>در File Manager سی‌پنل پوشه <code>config</code> را باز کنید.</li>
            <li>با دکمه <strong>+ File</strong> فایلی به نام <code>install.key</code> بسازید.</li>
            <li>روی آن <strong>Edit</strong> بزنید، یکی از رشته‌های زیر را درونش بگذارید و ذخیره کنید.</li>
        </ol>
        <p class="notice"><code><?= h($exampleKey) ?></code></p>
        <p class="muted">این رشته فقط یک مثال است؛ هر رشته تصادفی حداقل ۱۶ نویسه را می‌توانید بگذارید.</p>
    </div>
    <p><a class="btn" href="">ساخته شد، ادامه</a></p>
<?php else: ?>
    <p>کلید نصب در فایل <code>config/install.key</code> است. همان را وارد کنید.</p>
    <form method="post" class="stack">
        <?= ins_csrf_field() ?>
        <input type="hidden" name="step" value="key">
        <label>کلید نصب
            <input type="password" name="install_key" required autocomplete="off" dir="ltr">
            <?= ins_error($errors, 'install_key') ?>
        </label>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">ادامه</button>
        </div>
    </form>
<?php endif; ?>
