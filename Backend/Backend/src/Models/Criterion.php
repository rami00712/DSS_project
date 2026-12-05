<?php
namespace DSS\Models;

use DSS\Database;

/**
 * Criteria data-access layer. The criteria list itself is fixed (six
 * official criteria) but the weights are editable via PUT /criteria/weights.
 */
final class Criterion
{
    public static function all(): array
    {
        $stmt = Database::pdo()->query('SELECT * FROM criteria ORDER BY code ASC');
        return array_map([self::class, 'map'], $stmt->fetchAll());
    }

    public static function updateWeights(array $weights): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE criteria SET weight = :w WHERE id = :id');
            foreach ($weights as $id => $w) {
                $stmt->execute([':w' => $w, ':id' => $id]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return self::all();
    }

    private static function map(array $row): array
    {
        return [
            'id'          => $row['id'],
            'code'        => $row['code'],
            'name'        => $row['name'],
            'type'        => $row['type'],
            'weight'      => (float) $row['weight'],
            'description' => $row['description'] ?? '',
            'updatedAt'   => self::iso($row['updated_at'] ?? null),
        ];
    }

    private static function iso($v): ?string
    {
        if (!$v) return null;
        $ts = is_numeric($v) ? (int) $v : strtotime($v);
        if (!$ts) return null;
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}
