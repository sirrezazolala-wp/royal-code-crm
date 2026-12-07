<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use RoyalCrm\Support\NotFoundException;

/**
 * مسیریاب ساده. دسترسی هر مسیر هنگام اجرا بررسی می‌شود:
 * guest (عمومی)، user (ورود لازم) یا admin (فقط مدیر).
 * پارامتر {id} فقط عدد می‌پذیرد و به نام پارامتر متد کنترلر داده می‌شود.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: array{0: string, 1: string}, access: string}> */
    private array $routes = [];

    /** @param array{0: string, 1: string} $handler */
    public function get(string $path, array $handler, string $access = 'user'): void
    {
        $this->add('GET', $path, $handler, $access);
    }

    /** @param array{0: string, 1: string} $handler */
    public function post(string $path, array $handler, string $access = 'user'): void
    {
        $this->add('POST', $path, $handler, $access);
    }

    /** @param array{0: string, 1: string} $handler */
    private function add(string $method, string $path, array $handler, string $access): void
    {
        $pattern = preg_replace_callback('#\{(\w+)\}|\.#', static function (array $m): string {
            if (!isset($m[1]) || $m[1] === '') {
                return '\.';
            }
            return '(?P<' . $m[1] . '>' . ($m[1] === 'id' ? '\d+' : '[^/]+') . ')';
        }, $path);

        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $pattern . '$#',
            'handler' => $handler,
            'access' => $access,
        ];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = $this->pathOf($uri);
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }

            $this->guard($route['access']);
            if ($method === 'POST') {
                Csrf::check();
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = ctype_digit($value) ? (int) $value : $value;
                }
            }
            [$class, $action] = $route['handler'];
            try {
                (new $class())->$action(...$params);
            } catch (NotFoundException) {
                View::abort(404);
            }
            return;
        }

        View::abort($pathMatched ? 405 : 404);
    }

    private function guard(string $access): void
    {
        if ($access === 'guest') {
            return;
        }
        $user = Auth::user();
        if ($user === null) {
            redirect('/login');
        }
        if ($access === 'admin' && $user['role'] !== 'admin') {
            View::abort(403);
        }
    }

    private function pathOf(string $uri): string
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $base = defined('APP_BASE_PATH')
            ? rtrim((string) APP_BASE_PATH, '/')
            : rtrim((string) config('app.base_path', ''), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        return '/' . trim($path, '/');
    }
}
