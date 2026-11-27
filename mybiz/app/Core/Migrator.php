<?php
declare(strict_types=1);

namespace App\Core;

/** Runs /migrations/NNN_name.sql files in order, once each. */
final class Migrator
{
    public static function run(string $dir): array
    {
        $pdo = DB::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $done = array_column(DB::all('SELECT name FROM migrations'), 'name');
        $files = glob(rtrim($dir, '/') . '/*.sql') ?: [];
        sort($files);
        $ran = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            $sql = (string)file_get_contents($file);
            foreach (self::split($sql) as $stmt) {
                $pdo->exec($stmt);
            }
            DB::insert('migrations', ['name' => $name]);
            $ran[] = $name;
        }
        return $ran;
    }

    /** Split on semicolons at line ends, ignoring comment lines. */
    private static function split(string $sql): array
    {
        $lines = array_filter(explode("\n", str_replace("\r", '', $sql)), fn($l) => !str_starts_with(ltrim($l), '--'));
        $parts = preg_split('/;\s*(\n|$)/', implode("\n", $lines)) ?: [];
        return array_values(array_filter(array_map('trim', $parts)));
    }
}
