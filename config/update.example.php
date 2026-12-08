<?php

declare(strict_types=1);

/*
 * نمونه تنظیمات به‌روزرسانی.
 * این فایل را به config/update.php کپی کنید و نشانی‌ها و کلید عمومی ناشر را تنظیم کنید.
 * config/update.php در گیت ذخیره نمی‌شود.
 */
return [
    'repo_url' => 'https://github.com/sirrezazolala-wp/royal-code-crm',
    'manifest_url' => 'https://github.com/sirrezazolala-wp/royal-code-crm/releases/latest/download/version.json',

    // در پیش‌انتشار دستی 0.4.0، Updater در کد hard-off است؛ این گزینه به‌تنهایی آن را فعال نمی‌کند.
    'auto_updates_enabled' => false,

    // محتوای کامل کلید عمومی RSA ناشر؛ کلید خصوصی فقط در GitHub Actions secret می‌ماند.
    'public_key' => '',

    // توکن GitHub فقط برای مخزن خصوصی، در صورت نیاز.
    'token' => '',

    // حداکثر حجم manifest یا بسته (بایت).
    'max_bytes' => 20971520,
];
