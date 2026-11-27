<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('STORAGE_PATH', BASE_PATH . '/storage');
define('PUBLIC_PATH', BASE_PATH . '/public');

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

App\Core\Env::load(BASE_PATH . '/.env');
require APP_PATH . '/helpers.php';

date_default_timezone_set('UTC');

set_exception_handler(function (Throwable $e): void {
    error_log((string)$e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    if (is_local()) {
        echo '<pre>' . e((string)$e) . '</pre>';
    } else {
        echo view('errors/500', [], 'layouts/plain');
    }
});
