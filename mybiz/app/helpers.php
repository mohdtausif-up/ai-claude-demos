<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Env;

function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function env(string $k, ?string $d = null): ?string { return Env::get($k, $d); }
function is_local(): bool { return env('APP_ENV', 'production') === 'local'; }
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function app_url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path; // already absolute (e.g. CDN media)
    }
    return rtrim((string)env('APP_URL', ''), '/') . '/' . ltrim($path, '/');
}

function url(string $path = ''): string { return '/' . ltrim($path, '/'); }

/** Cache-busted asset URL; served from ASSET_CDN_URL when configured (Phase 4 CDN). */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return rtrim((string)env('ASSET_CDN_URL', ''), '/') . '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

/** Public URL of an uploaded file; served from MEDIA_CDN_URL when configured. */
function media_url(?string $path): string
{
    return $path ? rtrim((string)env('MEDIA_CDN_URL', ''), '/') . '/uploads/' . ltrim($path, '/') : '';
}

function redirect(string $to, int $code = 302): never
{
    header('Location: ' . $to, true, $code);
    exit;
}

function back(string $fallback = '/'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = parse_url(app_url(), PHP_URL_HOST);
    redirect(($ref && parse_url($ref, PHP_URL_HOST) === $host) ? $ref : $fallback);
}

function wants_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_starts_with((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/api/');
}

function json_response(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Request body as array: JSON body or form POST. */
function input(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) {
        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
    } else {
        $data = $_POST;
    }
    return $data;
}

function str_in(array $src, string $key, int $max = 255): string
{
    $v = $src[$key] ?? '';
    return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
}

function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
function csrf_token(): string { return Csrf::token(); }

function view(string $name, array $data = [], ?string $layout = 'layouts/marketing'): string
{
    $render = function (string $__file, array $__data): string {
        extract($__data, EXTR_SKIP);
        ob_start();
        require $__file;
        return (string)ob_get_clean();
    };
    $file = APP_PATH . '/Views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException("View not found: $name");
    }
    $content = $render($file, $data);
    if ($layout === null) {
        return $content;
    }
    return $render(APP_PATH . '/Views/' . $layout . '.php', $data + ['content' => $content]);
}

function render(string $name, array $data = [], ?string $layout = 'layouts/marketing'): never
{
    header('Content-Type: text/html; charset=utf-8');
    echo view($name, $data, $layout);
    exit;
}

function partial(string $name, array $data = []): string { return view($name, $data, null); }

function not_found(string $msg = 'Page not found'): never
{
    http_response_code(404);
    if (wants_json()) {
        json_response(['error' => $msg], 404);
    }
    echo view('errors/404', ['message' => $msg], 'layouts/plain');
    exit;
}

function abort(int $code, string $msg): never
{
    if (wants_json()) {
        json_response(['error' => $msg], $code);
    }
    http_response_code($code);
    echo view('errors/generic', ['code' => $code, 'message' => $msg], 'layouts/plain');
    exit;
}

/** i18n â€” all UI strings may go through t(); v1 ships English only. */
function t(string $key, array $repl = []): string
{
    static $strings = null;
    $strings ??= require APP_PATH . '/Lang/en.php';
    $s = $strings[$key] ?? $key;
    foreach ($repl as $k => $v) {
        $s = str_replace(':' . $k, (string)$v, $s);
    }
    return $s;
}

function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
function now_sql(): string { return now()->format('Y-m-d H:i:s'); }

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

/** Privacy: IPs are never stored raw for analytics â€” salted daily hash. */
function ip_hash(?string $ip = null): string
{
    return hash('sha256', (env('APP_KEY', '') ?? '') . '|' . gmdate('Y-m-d') . '|' . ($ip ?? client_ip()));
}

function jdecode(?string $json, mixed $default = []): mixed
{
    if ($json === null || $json === '') {
        return $default;
    }
    $v = json_decode($json, true);
    return $v ?? $default;
}

function jencode(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

function money(?string $amount, array $site): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    $n = (float)$amount;
    $s = (floor($n) == $n) ? number_format($n, 0) : number_format($n, 2);
    return ($site['symbol_position'] ?? 'before') === 'after' ? $s . ' ' . $site['currency_symbol'] : $site['currency_symbol'] . $s;
}

function sign(string $data): string { return hash_hmac('sha256', $data, (string)env('APP_KEY', 'dev')); }

function like_btn(string $type, int $id, int $count): string
{
    return '<button type="button" class="like-btn" data-like="' . e($type) . '" data-id="' . $id . '" aria-pressed="false" aria-label="Like">'
        . icon('heart') . '<span class="like-count">' . ($count ?: '') . '</span></button>';
}

function icon(string $name, string $class = 'ico'): string
{
    return '<svg class="' . e($class) . '" aria-hidden="true"><use href="/assets/img/icons.svg#' . e($name) . '"></use></svg>';
}
