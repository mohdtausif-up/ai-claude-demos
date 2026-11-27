<?php
declare(strict_types=1);

/** Daily DB backup (schedule with cron): php bin/backup.php — copies offsite are an ops task (PRD NFR Availability). */
require dirname(__DIR__) . '/app/bootstrap.php';

[$ok, $msg] = App\Services\Backup::run();
echo ($ok ? 'OK ' : 'FAILED ') . $msg . PHP_EOL;
exit($ok ? 0 : 1);
