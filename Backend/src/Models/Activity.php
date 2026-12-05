<?php
namespace DSS\Models;

use DSS\Database;

/**
 * Activity feed — the recent-events log surfaced on the dashboard.
 */
final class Activity
{
    public static function recent(int $limit = 5): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM activities ORDER BY created_at DESC LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map([self::class, 'map'], $stmt->fetchAll());
    }

    public static function log(string $text, string $type = 'general'): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO activities (id, type, text) VALUES (:id, :type, :text)'
        );
        $stmt->execute([
            ':id'   => self::newId(),
            ':type' => $type,
            ':text' => $text,
        ]);
        // Cap the log so it doesn't grow forever.
        Database::pdo()->exec('DELETE FROM activities WHERE id NOT IN (SELECT id FROM (SELECT id FROM activities ORDER BY created_at DESC LIMIT 40) AS keep_set)');
    }

    private static function map(array $row): array
    {
        return [
            'id'    => $row['id'],
            'type'  => $row['type'],
            'text'  => $row['text'],
            'at'    => self::iso($row['created_at']),
        ];
    }

    private static function iso($v): ?string
    {
        if (!$v) return null;
        $ts = is_numeric($v) ? (int) $v : strtotime($v);
        if (!$ts) return null;
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }

    private static function newId(): string
    {
        return 'A-' . str_pad((string) random_int(1, 9999999), 7, '0', STR_PAD_LEFT);
    }
}
