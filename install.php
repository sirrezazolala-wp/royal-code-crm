<?php

declare(strict_types=1);

/*
 * فقط برای وقتی که Document Root روی همین پوشه پروژه است، یا پروژه در
 * زیرپوشه‌ای از public_html است و آدرس برنامه /crm است.
 *
 * حالت توصیه‌شده: Document Root = پوشه public؛ در آن حالت آدرس نصب
 * https://<دامنه>/install.php است و این فایل استفاده نمی‌شود.
 */

require __DIR__ . '/public/install.php';
