<?php
namespace DSS;

/**
 * Lightweight PDO wrapper.
 *
 * Supports both MySQL (production) and SQLite (zero-config local testing).
 * Uses a singleton-style accessor so the connection is reused across the
 * request lifecycle without any DI container.
 */
final class Database
{
    private static ?\PDO $pdo = null;
    private static ?array $config = null;

    public static function init(array $config): void
    {
        self::$config = $config;
    }

    public static function pdo(): \PDO
    {
        if (self::$pdo instanceof \PDO) {
            return self::$pdo;
        }
        if (self::$config === null) {
            throw new \RuntimeException('Database not initialised — call Database::init($config) first.');
        }

        $cfg = self::$config['database'];
        if ($cfg['driver'] === 'sqlite') {
            $dsn = 'sqlite:' . $cfg['sqlite_path'];
            self::$pdo = new \PDO($dsn, null, null, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Enable foreign keys in SQLite
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'],
                (int) $cfg['port'],
                $cfg['database'],
                $cfg['charset']
            );
            self::$pdo = new \PDO($dsn, $cfg['username'], $cfg['password'], [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
                \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$cfg['charset']}",
            ]);
        }
        return self::$pdo;
    }

    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
