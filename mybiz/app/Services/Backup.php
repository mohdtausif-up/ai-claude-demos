<?php
declare(strict_types=1);

namespace App\Services;

/** Database backups (A15): gzip'd mysqldump in storage/backups, newest 14 kept. */
final class Backup
{
    public const KEEP = 14;

    public static function dir(): string
    {
        $d = STORAGE_PATH . '/backups';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d;
    }

    /** @return array{0:bool,1:string} [ok, message or filename] */
    public static function run(): array
    {
        $file = self::dir() . '/bizpage-' . gmdate('Ymd-His') . '.sql.gz';
        $cmd = sprintf('mysqldump --single-transaction --routines --no-tablespaces -h %s -P %s -u %s %s | gzip -c > %s',
            escapeshellarg((string)env('DB_HOST', 'db')), escapeshellarg((string)env('DB_PORT', '3306')),
            escapeshellarg((string)env('DB_USER', 'bizpage')), escapeshellarg((string)env('DB_NAME', 'bizpage')), escapeshellarg($file));
        $proc = proc_open(['/bin/sh', '-c', 'set -o pipefail 2>/dev/null; ' . $cmd], [2 => ['pipe', 'w']], $pipes, null,
            ['MYSQL_PWD' => (string)env('DB_PASS', ''), 'PATH' => '/usr/local/bin:/usr/bin:/bin']);
        if (!is_resource($proc)) {
            return [false, 'Could not start mysqldump.'];
        }
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || !is_file($file) || filesize($file) < 200) {
            @unlink($file);
            return [false, 'Backup failed: ' . trim((string)$err)];
        }
        self::prune();
        return [true, basename($file)];
    }

    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/bizpage-*.sql.gz') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => filesize($f), 'mtime' => filemtime($f)];
        }
        usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    public static function path(string $name): ?string
    {
        if (!preg_match('/^bizpage-\d{8}-\d{6}\.sql\.gz$/', $name)) {
            return null; // no path traversal
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    private static function prune(): void
    {
        foreach (array_slice(self::list(), self::KEEP) as $old) {
            @unlink(self::dir() . '/' . $old['name']);
        }
    }
}
