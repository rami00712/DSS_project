<?php
namespace DSS\Controllers;

use DSS\Models\Activity;
use DSS\Models\Criterion;
use DSS\Models\Evaluation;
use DSS\Models\Specialization;
use DSS\Models\Student;
use DSS\Response;
use DSS\Validator;

final class EvaluationsController
{
    public function index(): void
    {
        Response::json(Evaluation::all());
    }

    public function show(string $id): void
    {
        $row = Evaluation::find($id);
        if (!$row) {
            throw new \DSS\NotFoundException('Evaluation not found.');
        }
        Response::json($row);
    }

    public function store(): void
    {
        $input = self::input();
        $studentId = (string) ($input['studentId'] ?? $input['student_id'] ?? '');
        if ($studentId === '') {
            throw new \DSS\ValidationException('studentId is required.', ['studentId' => 'Required.']);
        }
        if (Student::find($studentId) === null) {
            throw new \DSS\ValidationException('Unknown student.', ['studentId' => 'Student does not exist.']);
        }
        $student = Student::find($studentId);
        $metadata = self::metadata($input, 'Evaluation — ' . ($student['fullName'] ?? $studentId));
        $scores = $input['scores'] ?? [];
        if (!is_array($scores)) {
            throw new \DSS\ValidationException('Invalid score matrix.', ['scores' => 'Scores must be an object.']);
        }
        $specs = Specialization::all();
        $crits = Criterion::all();
        $matrix = Validator::scoreMatrix(
            $scores,
            $specs,
            $crits,
            \DSS\Config::get('rules'),
            $metadata['status'] !== 'draft'
        );

        $created = Evaluation::create([
            'student_id' => $studentId,
            'label'      => $metadata['label'],
            'status'     => $metadata['status'],
        ], $matrix);
        Activity::log('New evaluation saved for <strong>' . self::esc($student['fullName'] ?? $studentId) . '</strong>', 'evaluation');
        Response::json($created, 201, 'Evaluation saved.');
    }

    public function update(string $id): void
    {
        $existing = Evaluation::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Evaluation not found.');
        }
        $input = self::input();
        $studentId = (string) ($input['studentId'] ?? $existing['studentId']);
        if (Student::find($studentId) === null) {
            throw new \DSS\ValidationException('Unknown student.', ['studentId' => 'Student does not exist.']);
        }
        $metadata = self::metadata($input, $existing['label'], $existing['status']);
        $scores = $input['scores'] ?? $existing['scores'];
        if (!is_array($scores)) {
            throw new \DSS\ValidationException('Invalid score matrix.', ['scores' => 'Scores must be an object.']);
        }
        $specs = Specialization::all();
        $crits = Criterion::all();
        $matrix = Validator::scoreMatrix(
            $scores,
            $specs,
            $crits,
            \DSS\Config::get('rules'),
            $metadata['status'] !== 'draft'
        );

        $updated = Evaluation::update($id, [
            'student_id' => $studentId,
            'label'      => $metadata['label'],
            'status'     => $metadata['status'],
        ], $matrix);
        Activity::log('Evaluation <strong>' . self::esc($id) . '</strong> updated', 'evaluation');
        Response::json($updated);
    }

    public function destroy(string $id): void
    {
        $existing = Evaluation::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Evaluation not found.');
        }
        Evaluation::delete($id);
        Activity::log('Evaluation <strong>' . self::esc($id) . '</strong> removed', 'evaluation');
        Response::json(['success' => true]);
    }

    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function metadata(array $input, string $defaultLabel, string $defaultStatus = 'saved'): array
    {
        $label = $input['label'] ?? $defaultLabel;
        $status = $input['status'] ?? $defaultStatus;
        $errors = [];
        if (!is_string($label) || trim($label) === '' || mb_strlen(trim($label)) > 200) {
            $errors['label'] = 'Label must be a non-empty string of at most 200 characters.';
        }
        if (!is_string($status) || !in_array($status, ['draft', 'saved', 'calculated'], true)) {
            $errors['status'] = 'Status must be "draft", "saved" or "calculated".';
        }
        if ($errors) {
            throw new \DSS\ValidationException('Invalid evaluation payload.', $errors);
        }
        return ['label' => trim($label), 'status' => $status];
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
