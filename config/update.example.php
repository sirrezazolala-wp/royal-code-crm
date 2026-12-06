<?php

declare(strict_types=1);

/*
 * نمونه تنظیمات بهروزرسانی.
 * این فایل را کپی کنید به config/update.php و مقادیر را تغییر دهید.
 * config/update.php در گیت ذخیره نمیشود.
 */
return [
    // نشانی فایل نسخهها. اگر مخزن عمومی باشد، همین نشانی کار میکند.
    'repo_url' => 'https://github.com/sirrezazolala-wp/royal-code-crm',
    'zip_url' => 'https://github.com/sirrezazolala-wp/royal-code-crm/archive/refs/heads/main.zip',
    'manifest_url' => 'https://raw.githubusercontent.com/sirrezazolala-wp/royal-code-crm/main/version.json',

    // توکن گیتهاب؛ فقط اگر نشانی خصوصی است و توکن لازم دارد.
    'token' => '',

    // حداکثر حجم بسته دانلودی یا آپلودی (بایت).
    'max_bytes' => 20971520,
];
