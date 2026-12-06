<?php

declare(strict_types=1);

/*
 * ورودی نصب‌کننده: https://<دامنه>/install.php
 *
 * اصل کار در app/install-page.php است تا آدرس /install هم، تا وقتی
 * config/config.php ساخته نشده، همین صفحه را نشان دهد.
 */

define('ROOT_PATH', dirname(__DIR__));

require __DIR__ . '/../app/install-page.php';
