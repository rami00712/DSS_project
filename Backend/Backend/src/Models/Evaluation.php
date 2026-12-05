<?php
namespace DSS\Models;

use DSS\Database;

/**
 * Evaluation data-access layer.
 *
 * Each evaluation has a 4x6 (or N x M) score matrix stored in
 * `evaluation_scores`. The score rows are kept denormalised for fast WSM
 * computation; the API returns them as `{scores: {P1: {C1: 9, ...}}}`.
 */
final class Evaluation
{
    public static function all(): array
    {
        $stmt = Database::pdo()->query(
            'SELECT e.*, s.full_name AS student_full_name
             FROM evaluations e
             LEFT JOIN students s ON s.id = e.student_id
             ORDER BY e.created_at DESC'
        );
        $rows = $stmt->fetchAll();
        $result = [];
        foreach ($rows as $r) {
            $result[] = self::map($r, self::scoresFor($r['id']));
        }
        return $result;
    }

    public static function find(string $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT e.*, s.full_name AS student_full_name
             FROM evaluations e
             LEFT JOIN students s ON s.id = e.student_id
             WHERE e.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) return null;
        return self::map($row, self::scoresFor($id));
    }

    public static function create(array $payload, array $scoreMatrix): array
    {
        $id = self::newId();
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO evaluations (id, student_id, label, status)
                 VALUES (:id, :sid, :label, :status)'
            );
            $stmt->execute([
                ':id'     => $id,
                ':sid'    => $payload['student_id'],
                ':label'  => $payload['label'] ?? '',
                ':status' => $payload['status'] ?? 'saved',
            ]);
            self::writeScores($pdo, $id, $scoreMatrix);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return self::find($id);
    }

    public static function update(string $id, array $payload, array $scoreMatrix): ?array
    {
        $existing = self::find($id);
        if (!$existing) return null;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE evaluations
                 SET student_id = :sid, label = :label, status = :status
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id'     => $id,
                ':sid'    => $payload['student_id'] ?? $existing['studentId'],
                ':label'  => $payload['label'] ?? $existing['label'],
                ':status' => $payload['status'] ?? 'saved',
            ]);
            // Replace scores wholesale
            $pdo->prepare('DELETE FROM evaluation_scores WHERE evaluation_id = :id')->execute([':id' => $id]);
            self::writeScores($pdo, $id, $scoreMatrix);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return self::find($id);
    }

    public static function delete(string $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM evaluations WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }

    private static function scoresFor(string $evaluationId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT spec_id, crit_id, score FROM evaluation_scores WHERE evaluation_id = :id'
        );
        $stmt->execute([':id' => $evaluationId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['spec_id']][$row['crit_id']] = (float) $row['score'];
        }
        return $out;
    }

    private static function writeScores(\PDO $pdo, string $evaluationId, array $scoreMatrix): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO evaluation_scores (evaluation_id, spec_id, crit_id, score)
             VALUES (:eid, :sid, :cid, :s)'
        );
        foreach ($scoreMatrix as $specId => $critScores) {
            foreach ($critScores as $critId => $score) {
                $stmt->execute([
                    ':eid' => $evaluationId,
                    ':sid' => $specId,
                    ':cid' => $critId,
                    ':s'   => $score,
                ]);
            }
        }
    }

    private static function map(array $row, array $scores): array
    {
        $studentName = $row['student_full_name'] ?? '';
        return [
            'id'         => $row['id'],
            'studentId'  => $row['student_id'],
            'studentName'=> $studentName,
            'label'      => $row['label'] ?: ('Evaluation — ' . ($studentName ?: $row['student_id'])),
            'status'     => $row['status'],
            'createdAt'  => self::iso($row['created_at']),
            'updatedAt'  => self::iso($row['updated_at']),
            'scores'     => $scores,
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
        // IDs remain opaque to the frontend. Random allocation avoids count-based
        // reuse after deletes and collisions between concurrent requests.
        return 'E-' . strtoupper(bin2hex(random_bytes(8)));
    }
}
