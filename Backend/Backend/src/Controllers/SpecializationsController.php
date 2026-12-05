<?php
namespace DSS\Controllers;

use DSS\Models\Activity;
use DSS\Models\Specialization;
use DSS\Response;
use DSS\Validator;

final class SpecializationsController
{
    public function index(): void
    {
        Response::json(Specialization::all());
    }

    public function show(string $id): void
    {
        $row = Specialization::find($id);
        if (!$row) {
            throw new \DSS\NotFoundException('Specialization not found.');
        }
        Response::json($row);
    }

    public function store(): void
    {
        $input = self::input();
        $data  = Validator::specialization($input);

        if (Specialization::codeExists($data['code'])) {
            throw new \DSS\ValidationException('A specialization with this code already exists.', [
                'code' => 'Code must be unique.',
            ]);
        }

        $created = Specialization::create($data);
        Activity::log('Specialization added: <strong>' . self::esc($created['name']) . '</strong>', 'specialization');
        Response::json($created, 201, 'Specialization created.');
    }

    public function update(string $id): void
    {
        $existing = Specialization::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Specialization not found.');
        }
        $input = self::input();
        $data  = Validator::specialization($input);

        if ($existing['predefined']) {
            // Predefined alternatives cannot change code, name or description drastically;
            // we still allow description/icon/color edits but reject code renames.
            if ($data['code'] !== $existing['code']) {
                throw new \DSS\ValidationException(
                    'The four predefined alternatives cannot be renamed.',
                    ['code' => 'Predefined codes are immutable.']
                );
            }
        } elseif (Specialization::codeExists($data['code'], $id)) {
            throw new \DSS\ValidationException('Another specialization already uses this code.', [
                'code' => 'Code must be unique.',
            ]);
        }

        $updated = Specialization::update($id, $data);
        Activity::log('Specialization updated: <strong>' . self::esc($updated['name']) . '</strong>', 'specialization');
        Response::json($updated);
    }

    public function destroy(string $id): void
    {
        $existing = Specialization::find($id);
        if (!$existing) {
            throw new \DSS\NotFoundException('Specialization not found.');
        }
        if ($existing['predefined']) {
            throw new \DSS\HttpException(
                'The four official alternatives cannot be deleted.',
                409
            );
        }
        Specialization::delete($id);
        Activity::log('Specialization removed: <strong>' . self::esc($existing['name']) . '</strong>', 'specialization');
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
