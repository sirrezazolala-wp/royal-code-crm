<?php

declare(strict_types=1);

/*
 * اجرای تست‌های واحد. نیازی به پایگاه داده یا افزونه خارجی نیست:
 *   php tests/run.php
 */

define('ROOT_PATH', dirname(__DIR__));

require ROOT_PATH . '/app/autoload.php';

require __DIR__ . '/TestCase.php';

foreach (glob(__DIR__ . '/Unit/*Test.php') ?: [] as $file) {
    require_once $file;
}

$passed = 0;
$failed = 0;
foreach (get_declared_classes() as $class) {
    if (!is_subclass_of($class, TestCase::class)) {
        continue;
    }
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            (new $class())->$method();
            $passed++;
        } catch (Throwable $e) {
            $failed++;
            echo 'FAIL ' . $class . '::' . $method . ' - ' . $e->getMessage() . PHP_EOL;
        }
    }
}

echo PHP_EOL . 'موفق: ' . $passed . '، ناموفق: ' . $failed . PHP_EOL;
exit($failed === 0 ? 0 : 1);
