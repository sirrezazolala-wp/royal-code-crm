<?php

declare(strict_types=1);

/*
 * نمونه تنظیمات CRM رویال‌کد.
 * این فایل را کپی کنید به config/config.php و مقادیر را تغییر دهید.
 * config/config.php نباید وارد گیت شود و نباید در دسترس عمومی باشد.
 */
return [
    'app' => [
        'name' => 'CRM رویال‌کد',
        'debug' => false,            // در محیط عملیاتی همیشه false باشد
        'base_path' => '',           // اگر برنامه در زیرپوشه دامنه است، مثلاً /crm
        'session_name' => 'royalcrm_sid',
        'session_idle_minutes' => 120,
        // کد یک‌بارمصرف راه‌اندازی اولیه (حداقل ۳۲ نویسه). پس از ساخت اولین مدیر، از فایل پاک یا خالی کنید.
        'setup_token' => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING_32_CHARS_MIN',
    ],
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'CHANGE_ME',
        'user' => 'CHANGE_ME',
        'password' => 'CHANGE_ME',
    ],
];
