<?php
namespace DSS\Models;

use DSS\Database;

/**
 * Specialization data-access layer.
 *
 * The four predefined alternatives (P1–P4) cannot be deleted. The frontend
 * treats `predefined` as a boolean; the database stores it as TINYINT(1).
 */
final class Specialization
{
    public static function all(): array
    {
        $stmt = Database::pdo()->query('SELECT * FROM specializations WHERE active = 1 ORDER BY predefined DESC, code ASC');
        return array_map([self::class, 'map'], $stmt->fetchAll());
    }

    public static function find(string $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM specializations WHERE id = :id AND active = 1 LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? self::map($row) : null;
    }

    public static function create(array $data): array
    {
        $id = $data['code'];
        $pdo = Database::pdo();
        $archived = $pdo->prepare('SELECT id FROM specializations WHERE (id = :id OR LOWER(code) = LOWER(:code)) AND active = 0 LIMIT 1');
        $archived->execute([':id' => $id, ':code' => $data['code']]);
        $existingId = $archived->fetchColumn();

        if ($existingId !== false) {
            $sql = 'UPDATE specializations
                    SET code = :code, name = :name, description = :desc,
                        icon = :icon, color = :color, active = 1
                    WHERE id = :id';
            $pdo->prepare($sql)->execute([
                ':id'    => $existingId,
                ':code'  => $data['code'],
                ':name'  => $data['name'],
                ':desc'  => $data['description'],
                ':icon'  => $data['icon'],
                ':color' => $data['color'],
            ]);
            return self::find((string) $existingId);
        }

        $sql = 'INSERT INTO specializations (id, code, name, description, icon, color, predefined, active)
                VALUES (:id, :code, :name, :desc, :icon, :color, :predef, 1)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id'    => $id,
            ':code'  => $data['code'],
            ':name'  => $data['name'],
            ':desc'  => $data['description'],
            ':icon'  => $data['icon'],
            ':color' => $data['color'],
            ':predef'=> !empty($data['predefined']) ? 1 : 0,
        ]);
        return self::find($id);
    }

    public static function update(string $id, array $data): array
    {
        $existing = self::find($id);
        if (!$existing) {
            return null;
        }
        $sql = 'UPDATE specializations
                SET code = :code, name = :name, description = :desc,
                    icon = :icon, color = :color
                WHERE id = :id';
        $params = [
            ':id'    => $id,
            ':code'  => $existing['predefined'] ? $existing['code'] : $data['code'],
            ':name'  => $data['name'],
            ':desc'  => $data['description'],
            ':icon'  => $data['icon'],
            ':color' => $data['color'],
        ];
        Database::pdo()->prepare($sql)->execute($params);
        return self::find($id);
    }

    public static function delete(string $id): bool
    {
        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT COUNT(*) FROM evaluation_scores WHERE spec_id = :id');
        $chk->execute([':id' => $id]);
        if ((int) $chk->fetchColumn() > 0) {
            // Retire custom alternatives so historical evaluation scores remain stored.
            $stmt = $pdo->prepare('UPDATE specializations SET active = 0 WHERE id = :id');
            return $stmt->execute([':id' => $id]);
        }
        $stmt = $pdo->prepare('DELETE FROM specializations WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    public static function codeExists(string $code, ?string $ignoreId = null): bool
    {
        $sql = 'SELECT 1 FROM specializations WHERE LOWER(code) = LOWER(:code) AND active = 1';
        $params = [':code' => $code];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $ignoreId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    private static function map(array $row): array
    {
        return [
            'id'          => $row['id'],
            'code'        => $row['code'],
            'name'        => $row['name'],
            'description' => $row['description'] ?? '',
            'icon'        => $row['icon'],
            'color'       => $row['color'],
            'predefined'  => (bool) $row['predefined'],
            'createdAt'   => self::iso($row['created_at'] ?? null),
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
