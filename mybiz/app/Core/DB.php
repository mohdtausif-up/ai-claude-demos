<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/** Thin PDO wrapper — prepared statements only. */
final class DB
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Env::get('DB_HOST', 'db'),
                Env::get('DB_PORT', '3306'),
                Env::get('DB_NAME', 'bizpage')
            );
            self::$pdo = new PDO($dsn, Env::get('DB_USER', 'bizpage'), Env::get('DB_PASS', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }

    private static ?PDO $read = null;

    /** Read replica for heavy read-only queries (directory, analytics). Falls back to the primary. */
    public static function readPdo(): PDO
    {
        $host = Env::get('DB_READ_HOST');
        if (!$host) {
            return self::pdo();
        }
        if (self::$read === null) {
            try {
                self::$read = new PDO(
                    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, Env::get('DB_READ_PORT', Env::get('DB_PORT', '3306')), Env::get('DB_NAME', 'bizpage')),
                    Env::get('DB_READ_USER', Env::get('DB_USER', 'bizpage')), Env::get('DB_READ_PASS', Env::get('DB_PASS', '')),
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 2]
                );
                self::$read->exec("SET time_zone = '+00:00'");
            } catch (\PDOException $e) {
                error_log('Read replica unavailable, using primary: ' . $e->getMessage());
                self::$read = self::pdo();
            }
        }
        return self::$read;
    }

    public static function readAll(string $sql, array $params = []): array
    {
        $st = self::readPdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function readValue(string $sql, array $params = []): mixed
    {
        $st = self::readPdo()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(',', array_map(fn($c) => "`$c`", $cols)),
            implode(',', array_fill(0, count($cols), '?'))
        );
        self::query($sql, array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    /** @param array<string,mixed> $where equality conditions joined with AND */
    public static function update(string $table, array $data, array $where): int
    {
        if (!$data) {
            return 0;
        }
        $set = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($data)));
        $cond = implode(' AND ', array_map(fn($c) => "`$c` = ?", array_keys($where)));
        $st = self::query("UPDATE `$table` SET $set WHERE $cond", [...array_values($data), ...array_values($where)]);
        return $st->rowCount();
    }

    public static function delete(string $table, array $where): int
    {
        $cond = implode(' AND ', array_map(fn($c) => "`$c` = ?", array_keys($where)));
        return self::query("DELETE FROM `$table` WHERE $cond", array_values($where))->rowCount();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn(); // nested: join the outer transaction
        }
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
