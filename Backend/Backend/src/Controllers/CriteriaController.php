<?php
namespace DSS\Controllers;

use DSS\Models\Activity;
use DSS\Models\Criterion;
use DSS\Response;
use DSS\Validator;

final class CriteriaController
{
    public function index(): void
    {
        Response::json(Criterion::all());
    }

    /**
     * PUT /api/criteria/weights
     * Body: { "weights": { "C1": 0.2, ... }, "reset": false }
     */
    public function updateWeights(): void
    {
        $input = self::input();
        $weights = $input['weights'] ?? [];
        if (!is_array($weights)) {
            throw new \DSS\ValidationException('weights must be an object.', ['weights' => 'Object expected.']);
        }

        $criteria = Criterion::all();

        // "reset" flag restores the official default weights defined in the schema.
        if (!empty($input['reset'])) {
            $defaultsByCode = \DSS\Config::get('rules.default_weights', []);
            $defaults = [];
            foreach ($criteria as $c) {
                if (!array_key_exists($c['code'], $defaultsByCode)) {
                    throw new \DSS\HttpException('Default weights are not configured for every criterion.', 500);
                }
                $defaults[$c['id']] = (float) $defaultsByCode[$c['code']];
            }
            $updated = Criterion::updateWeights($defaults);
            Activity::log('Criteria reset to <strong>official WSM defaults</strong>', 'criteria');
            Response::json($updated, 200, 'Weights reset to official defaults.');
        }

        $clean = Validator::weights($weights, $criteria, (float) \DSS\Config::get('rules.weight_tolerance', 0.0005));
        $updated = Criterion::updateWeights($clean);
        Activity::log('Criterion weights updated and validated to <strong>100%</strong>', 'criteria');
        Response::json($updated, 200, 'Weights saved.');
    }

    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw === '') return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
