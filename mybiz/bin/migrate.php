<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$ran = App\Core\Migrator::run(BASE_PATH . '/migrations');
echo $ran ? 'Migrated: ' . implode(', ', $ran) . PHP_EOL : 'Nothing to migrate.' . PHP_EOL;
