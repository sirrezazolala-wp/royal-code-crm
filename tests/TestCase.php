<?php

declare(strict_types=1);

abstract class TestCase
{
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(trim($message . ' مورد انتظار: ' . var_export($expected, true)
                . '، دریافتی: ' . var_export($actual, true)));
        }
    }

    protected function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new RuntimeException(trim($message . ' شرط برقرار نیست.'));
        }
    }

    /** @param callable(): mixed $work */
    protected function assertThrows(string $exceptionClass, callable $work, string $message = ''): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new RuntimeException(trim($message . ' استثنای نامنتظره: ' . get_class($e)));
        }
        throw new RuntimeException(trim($message . ' استثنا پرتاب نشد.'));
    }
}
