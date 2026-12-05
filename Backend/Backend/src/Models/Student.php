<?php
namespace DSS\Models;

use DSS\Database;

/**
 * Student data-access layer. All read/write operations go through here so
 * controllers stay free of raw SQL.
 */
final class Student
{
    public static function all(): array
    {
        $stmt = Database::pdo()->query('SELECT * FROM students WHERE active = 1 ORDER BY student_id ASC');
        return array_map([self::class, 'map'], $stmt->fetchAll());
    }

    public static function find(string $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM students WHERE id = :id AND active = 1 LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? self::map($row) : null;
    }

    public static function create(array $data): array
    {
        // The student id is derived from the studentId when not provided
        // so the frontend's mock contract (id === studentId) is preserved.
        $id = $data['student_id'];
        $pdo = Database::pdo();

        // Reactivate an archived student row if the same ID is re-registered.
        $archived = $pdo->prepare('SELECT id FROM students WHERE (id = :id OR LOWER(student_id) = LOWER(:sid)) AND active = 0 LIMIT 1');
        $archived->execute([':id' => $id, ':sid' => $data['student_id']]);
        $existingId = $archived->fetchColumn();

        if ($existingId !== false) {
            $sql = 'UPDATE students
                    SET student_id = :sid, full_name = :name, email = :email, program = :program,
                        level = :level, average = :average, status = :status, active = 1
                    WHERE id = :id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':id'      => $existingId,
                ':sid'     => $data['student_id'],
                ':name'    => $data['full_name'],
                ':email'   => $data['email'],
                ':program' => $data['program'],
                ':level'   => $data['level'],
                ':average' => $data['average'],
                ':status'  => $data['status'],
            ]);
            return self::find((string) $existingId);
        }

        $sql = 'INSERT INTO students (id, student_id, full_name, email, program, level, average, status, active)
                VALUES (:id, :sid, :name, :email, :program, :level, :average, :status, 1)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id'       => $id,
            ':sid'      => $data['student_id'],
            ':name'     => $data['full_name'],
            ':email'    => $data['email'],
            ':program'  => $data['program'],
            ':level'    => $data['level'],
            ':average'  => $data['average'],
            ':status'   => $data['status'],
        ]);
        return self::find($id);
    }

    public static function update(string $id, array $data): array
    {
        $sql = 'UPDATE students
                SET student_id = :sid, full_name = :name, email = :email, program = :program,
                    level = :level, average = :average, status = :status
                WHERE id = :id';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute([
            ':id'      => $id,
            ':sid'     => $data['student_id'],
            ':name'    => $data['full_name'],
            ':email'   => $data['email'],
            ':program' => $data['program'],
            ':level'   => $data['level'],
            ':average' => $data['average'],
            ':status'  => $data['status'],
        ]);
        return self::find($id);
    }

    public static function delete(string $id): bool
    {
        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT COUNT(*) FROM evaluations WHERE student_id = :id');
        $chk->execute([':id' => $id]);
        if ((int) $chk->fetchColumn() > 0) {
            // Archive the profile so evaluations keep their foreign-key and name history.
            $stmt = $pdo->prepare('UPDATE students SET active = 0 WHERE id = :id');
            return $stmt->execute([':id' => $id]);
        }
        $stmt = $pdo->prepare('DELETE FROM students WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    public static function studentIdExists(string $studentId, ?string $ignoreId = null): bool
    {
        $sql = 'SELECT 1 FROM students WHERE LOWER(student_id) = LOWER(:sid) AND active = 1';
        $params = [':sid' => $studentId];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $ignoreId;
        }
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Convert a DB row into the API payload format the frontend expects.
     */
    private static function map(array $row): array
    {
        return [
            'id'        => $row['id'],
            'studentId' => $row['student_id'],
            'fullName'  => $row['full_name'],
            'email'     => $row['email'],
            'program'   => $row['program'],
            'level'     => $row['level'],
            'average'   => (float) $row['average'],
            'status'    => $row['status'],
            'createdAt' => self::iso($row['created_at'] ?? null),
            'updatedAt' => self::iso($row['updated_at'] ?? null),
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
