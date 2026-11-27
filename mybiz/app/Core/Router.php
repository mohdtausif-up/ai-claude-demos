<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int,array{0:string,1:string,2:callable|array}> */
    private array $routes = [];

    public function get(string $pattern, callable|array $handler): void { $this->routes[] = ['GET', $pattern, $handler]; }
    public function post(string $pattern, callable|array $handler): void { $this->routes[] = ['POST', $pattern, $handler]; }

    public function dispatch(string $method, string $uri): void
    {
        $path = '/' . trim((string)parse_url($uri, PHP_URL_PATH), '/');
        $allowed = false;
        foreach ($this->routes as [$m, $pattern, $handler]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
            if (!preg_match($regex, $path, $mm)) {
                continue;
            }
            if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                $allowed = true;
                continue;
            }
            $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
            if (is_array($handler)) {
                [$class, $fn] = $handler;
                (new $class())->$fn(...$params);
            } else {
                $handler(...$params);
            }
            return;
        }
        if ($allowed) {
            http_response_code(405);
            echo 'Method not allowed';
            return;
        }
        not_found();
    }
}
