<?php
namespace DSS;

/**
 * Input validation utilities. All validators throw `ValidationException` on
 * failure so the router can convert them to HTTP 422 responses.
 */
final class Validator
{
    public static function student(array $input, bool $isUpdate = false): array
    {
        $errors = [];
        $studentId = self::str($input['studentId'] ?? $input['student_id'] ?? '');
        $fullName  = self::str($input['fullName']  ?? $input['full_name']  ?? '');
        $email     = self::str($input['email']     ?? '');
        $program   = self::str($input['program']   ?? '');
        $level     = self::str($input['level']     ?? '');
        $average   = self::num($input['average']   ?? null);
        $status    = self::str($input['status']    ?? 'active');

        if (!preg_match('/^[A-Za-z0-9_-]{3,20}$/', $studentId)) {
            $errors['studentId'] = 'Student ID must be 3–20 letters, digits, dashes or underscores.';
        }
        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 80) {
            $errors['fullName'] = 'Full name must be 3–80 characters.';
        }
        if ($email === '' || mb_strlen($email) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid email of at most 160 characters is required.';
        }
        if ($program !== '' && mb_strlen($program) > 80) {
            $errors['program'] = 'Program must be at most 80 characters.';
        }
        if ($level !== '' && mb_strlen($level) > 40) {
            $errors['level'] = 'Level must be at most 40 characters.';
        }
        if ($average < 0 || $average > 20) {
            $errors['average'] = 'Average must be between 0 and 20.';
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status must be "active" or "inactive".';
        }

        if ($errors) {
            throw new ValidationException('Invalid student payload.', $errors);
        }

        return [
            'student_id' => $studentId,
            'full_name'  => $fullName,
            'email'      => $email,
            'program'    => $program,
            'level'      => $level,
            'average'    => round($average, 2),
            'status'     => $status,
        ];
    }

    public static function specialization(array $input): array
    {
        $errors = [];
        $code  = self::str($input['code']  ?? '');
        $name  = self::str($input['name']  ?? '');
        $desc  = self::str($input['description'] ?? '');
        $icon  = self::str($input['icon']  ?? 'layers');
        $color = self::str($input['color'] ?? '#2563eb');
        $predefined = isset($input['predefined']) ? (bool) $input['predefined'] : false;

        if ($code === '' || !preg_match('/^[A-Za-z0-9_-]{1,16}$/', $code)) {
            $errors['code'] = 'Code is required (letters, digits, dash or underscore).';
        }
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Name is required (max 120 characters).';
        }
        if (mb_strlen($desc) < 10 || mb_strlen($desc) > 5000) {
            $errors['description'] = 'Description must be 10–5000 characters.';
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors['color'] = 'Color must be a hex code such as #2563eb.';
        }
        if (mb_strlen($icon) > 40) {
            $errors['icon'] = 'Icon name must be at most 40 characters.';
        }
        if ($errors) {
            throw new ValidationException('Invalid specialization payload.', $errors);
        }
        return [
            'code'        => $code,
            'name'        => $name,
            'description' => $desc,
            'icon'        => $icon,
            'color'       => $color,
            // Public clients may create only custom alternatives.
            'predefined'  => false,
        ];
    }

    /**
     * Validate a complete weights map.
     *
     * @param array<string,float|int|string> $weights
     * @param array<int,array{id:string,code:string,name:string,type:string,weight:float}> $criteria
     * @param float $tolerance
     * @return array<string,float> validated weights (floats)
     */
    public static function weights(array $weights, array $criteria, float $tolerance): array
    {
        $errors = [];
        $sum = 0.0;
        $clean = [];
        foreach ($criteria as $c) {
            $raw = $weights[$c['id']] ?? $weights[$c['code']] ?? null;
            if ($raw === null || !is_numeric($raw)) {
                $errors[$c['id']] = "Weight for {$c['name']} is required.";
                continue;
            }
            $w = (float) $raw;
            if ($w < 0 || $w > 1) {
                $errors[$c['id']] = "Weight for {$c['name']} must be between 0 and 1.";
                continue;
            }
            $clean[$c['id']] = round($w, 4);
            $sum += $w;
        }
        if (!$errors && abs($sum - 1.0) > $tolerance) {
            throw new ValidationException(
                sprintf('Weights must sum to 1.00 (current sum: %.4f).', $sum),
                ['weights' => sprintf('Sum is %.4f, expected 1.0000 (±%.4f).', $sum, $tolerance)]
            );
        }
        if ($errors) {
            throw new ValidationException('Invalid weights.', $errors);
        }
        return $clean;
    }

    /**
     * Validate a full score matrix for an evaluation.
     *
     * @param array<string,array<string,int|float|string>> $scores  specId => critId => score
     * @param array<int,array{id:string}> $specializations
     * @param array<int,array{id:string}> $criteria
     */
    public static function scoreMatrix(array $scores, array $specializations, array $criteria, array $rules, bool $requireComplete = true): array
    {
        $errors = [];
        $clean = [];
        $knownSpecs = array_column($specializations, 'id');
        $knownCriteria = array_column($criteria, 'id');
        foreach ($scores as $specId => $row) {
            if (!in_array((string) $specId, $knownSpecs, true)) {
                $errors[(string) $specId] = 'Unknown specialization.';
                continue;
            }
            if (!is_array($row)) {
                $errors[(string) $specId] = 'Scores for a specialization must be an object.';
                continue;
            }
            foreach ($row as $critId => $_value) {
                if (!in_array((string) $critId, $knownCriteria, true)) {
                    $errors["{$specId}.{$critId}"] = 'Unknown criterion.';
                }
            }
        }
        foreach ($specializations as $s) {
            if (!$requireComplete && !isset($scores[$s['id']])) {
                $clean[$s['id']] = [];
                continue;
            }
            if (!isset($scores[$s['id']]) || !is_array($scores[$s['id']])) {
                $errors[$s['id']] = "Scores for specialization {$s['id']} are missing.";
                continue;
            }
            $row = [];
            foreach ($criteria as $c) {
                $raw = $scores[$s['id']][$c['id']] ?? null;
                if (($raw === null || $raw === '') && !$requireComplete) {
                    continue;
                }
                if ($raw === null || $raw === '') {
                    $errors["{$s['id']}.{$c['id']}"] = "Score for {$s['id']}/{$c['id']} is required.";
                    continue;
                }
                if (!is_numeric($raw)) {
                    $errors["{$s['id']}.{$c['id']}"] = "Score must be numeric.";
                    continue;
                }
                $v = (float) $raw;
                if ($v < $rules['score_min'] || $v > $rules['score_max']) {
                    $errors["{$s['id']}.{$c['id']}"] = sprintf(
                        'Score must be between %d and %d.',
                        $rules['score_min'], $rules['score_max']
                    );
                    continue;
                }
                $row[$c['id']] = round($v, 2);
            }
            $clean[$s['id']] = $row;
        }
        if ($errors) {
            throw new ValidationException('Invalid score matrix.', $errors);
        }
        return $clean;
    }

    private static function str($v): string
    {
        return is_string($v) ? trim($v) : (is_numeric($v) ? (string) $v : '');
    }

    private static function num($v): float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        return 0.0;
    }
}
