<?php

declare(strict_types=1);

/*
 * فقط برای وقتی که Document Root روی همین پوشه پروژه است
 * (یعنی پوشه public را نمی‌توانید Document Root کنید).
 *
 * حالت توصیه‌شده: Document Root = پوشه public؛ در آن حالت این فایل
 * استفاده نمی‌شود و برنامه از public/index.php اجرا می‌شود.
 */

require __DIR__ . '/public/index.php';
