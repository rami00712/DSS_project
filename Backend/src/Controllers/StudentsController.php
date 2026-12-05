<?php
namespace DSS\Controllers;

use DSS\Models\Activity;
use DSS\Models\Student;
use DSS\Response;
use DSS\Validator;

final class StudentsController
{
    public function index(): void
    {
        Response::json(Student::all());
    }

    public function show(string $id): void
    {
        $student = Student::find($id);
        if (!$student) {
            throw new \DSS\NotFoundException('Student not found.');
        }
        Response::json($student);
    }

    public function store(): void
    {
        $input  = self::input();
        $data   = Validator::student($input);

        if (Student::find($data['student_id']) !== null) {
            throw new \DSS\ValidationException('A student with this ID already exists.', [
                'studentId' => 'Student ID must be unique.',
            ]);
        }
        if (Student::studentIdExists($data['student_id'])) {
            throw new \DSS\ValidationException('A student with this ID already exists.', [
                'studentId' => 'Student ID must be unique.',
            ]);
        }

        $created = Student::create($data);
        Activity::log('Student record created for <strong>' . self::esc($created['fullName']) . '</strong>', 'student');
        Response::json($created, 201, 'Student created.');
    }

    public function update(string $id): void
    {
        $existing = Student::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Student not found.');
        }
        $input = self::input();
        $data  = Validator::student($input);
        if (Student::studentIdExists($data['student_id'], $id)) {
            throw new \DSS\ValidationException('Another student already uses this ID.', [
                'studentId' => 'Student ID must be unique.',
            ]);
        }
        $updated = Student::update($id, $data);
        Activity::log('Student record updated for <strong>' . self::esc($updated['fullName']) . '</strong>', 'student');
        Response::json($updated);
    }

    public function destroy(string $id): void
    {
        $existing = Student::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Student not found.');
        }
        Student::delete($id);
        Activity::log('Student record removed: <strong>' . self::esc($existing['fullName']) . '</strong>', 'student');
        Response::json(['success' => true]);
    }

    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
