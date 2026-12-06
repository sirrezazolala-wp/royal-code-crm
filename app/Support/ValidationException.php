<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

use RuntimeException;

/**
 * خطای اعتبارسنجی یا قاعده کسب‌وکار. کلید آرایه نام فیلد است؛ 'form' برای خطای کلی فرم.
 */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', array_values($errors)));
    }
}
