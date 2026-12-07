<?php

declare(strict_types=1);

/*
 * فقط برای وقتی که Document Root روی همین پوشه پروژه است
 * (یعنی پوشه public را نمی‌توانید Document Root کنید).
 *
 * حالت توصیه‌شده: Document Root = پوشه public؛ در آن حالت این فایل
 * استفاده نمی‌شود و برنامه از public/index.php اجرا می‌شود.
 */

// فایل‌های عمومی (CSS، JS، فونت) و پوشه‌ی برنامه زیر public هستند، ولی
// برنامه از همین فایل ریشه اجرا می‌شود؛ asset() با این ثابت مسیر درست می‌سازد.
define('ROOT_PUBLIC_SHIM', true);

require __DIR__ . '/public/index.php';
