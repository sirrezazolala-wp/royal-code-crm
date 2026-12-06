<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Auth;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\View;
use RoyalCrm\Support\ValidationException;

abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function view(string $template, array $data = [], string $layout = 'layout'): void
    {
        View::render($template, $data, $layout);
    }

    protected function userId(): int
    {
        return (int) (Auth::user()['id'] ?? 0);
    }

    protected function success(string $message): void
    {
        Session::flash('success', $message);
    }

    /** خطاهای یک عملیات POST را به صورت پیام نشان می‌دهد و به همان مسیر برمی‌گردد. */
    protected function failBack(ValidationException $e, string $path): never
    {
        foreach ($e->errors as $message) {
            Session::flash('error', $message);
        }
        redirect($path);
    }
}
