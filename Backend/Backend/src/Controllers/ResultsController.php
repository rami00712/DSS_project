<?php
namespace DSS\Controllers;

use DSS\Models\Activity;
use DSS\Models\Criterion;
use DSS\Models\Evaluation;
use DSS\Models\Specialization;
use DSS\Response;
use DSS\Wsm;

final class ResultsController
{
    /**
     * GET /api/results?evaluation_id=E-1001
     * Returns the authoritative WSM result for one evaluation.
     */
    public function show(): void
    {
        $evaluationId = $_GET['evaluation_id'] ?? $_GET['evaluationId'] ?? null;
        if (!$evaluationId) {
            // No id given → return aggregated ranking across all evaluations.
            $this->aggregate();
            return;
        }
        $evaluation = Evaluation::find($evaluationId);
        if (!$evaluation) {
            throw new \DSS\NotFoundException('Evaluation not found.');
        }
        self::assertCalculable($evaluation);
        $wsm = Wsm::compute($evaluation, Criterion::all(), Specialization::all());
        Response::json($wsm);
    }

    /**
     * POST /api/results/calculate  { "evaluation_id": "E-1001" }
     * Same as GET but explicitly triggered by the frontend when saving a
     * fresh evaluation; logs an activity entry so the dashboard updates.
     */
    public function calculate(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $input = json_decode($raw, true) ?: [];
        $id = $input['evaluation_id'] ?? $input['evaluationId'] ?? null;
        if (!$id) {
            throw new \DSS\ValidationException('evaluation_id is required.', ['evaluation_id' => 'Required.']);
        }
        $evaluation = Evaluation::find($id);
        if (!$evaluation) {
            throw new \DSS\NotFoundException('Evaluation not found.');
        }
        self::assertCalculable($evaluation);
        $wsm = Wsm::compute($evaluation, Criterion::all(), Specialization::all());
        Activity::log('WSM recomputed for evaluation <strong>' . self::esc($id) . '</strong>', 'evaluation');
        Response::json($wsm);
    }

    private function aggregate(): void
    {
        $specializations = Specialization::all();
        $criteria        = Criterion::all();
        $evaluations     = Evaluation::all();

        $totals = []; $counts = [];
        foreach ($specializations as $s) { $totals[$s['id']] = 0.0; $counts[$s['id']] = 0; }

        foreach ($evaluations as $ev) {
            if ($ev['status'] === 'draft' || !self::isComplete($ev, $specializations, $criteria)) continue;
            $wsm = Wsm::compute($ev, $criteria, $specializations);
            foreach ($wsm['rows'] as $r) {
                $totals[$r['id']]  += (float) $r['final'];
                $counts[$r['id']]  += 1;
            }
        }
        $rows = array_map(function ($s) use ($totals, $counts) {
            $avg = $counts[$s['id']] ? $totals[$s['id']] / $counts[$s['id']] : 0.0;
            return [
                'id'       => $s['id'],
                'code'     => $s['code'],
                'name'     => $s['name'],
                'icon'     => $s['icon'],
                'color'    => $s['color'],
                'final'    => round($avg, 6),
                'percent'  => round($avg * 100, 2),
                'n'        => $counts[$s['id']],
            ];
        }, $specializations);
        usort($rows, fn($a, $b) => $b['final'] <=> $a['final'] ?: strcmp($a['code'], $b['code']));
        $highest = $rows ? (float) $rows[0]['final'] : 0.0;
        $tied = array_values(array_filter($rows, fn($r) => abs((float) $r['final'] - $highest) < Wsm::EPS));
        $hasTie = count($tied) > 1;
        foreach ($rows as $i => &$row) {
            $row['rank'] = $hasTie && abs((float) $row['final'] - $highest) < Wsm::EPS ? 1 : $i + 1;
            $row['isTied'] = $hasTie && $row['rank'] === 1;
            $row['isWinner'] = !$hasTie && $i === 0;
        }
        unset($row);

        Response::json([
            'method'  => Wsm::METHOD,
            'mode'    => 'aggregate',
            'rows'    => $rows,
            'best'    => $hasTie ? null : ($rows[0] ?? null),
            'tie'     => ['hasTie' => $hasTie, 'ids' => array_column($tied, 'id')],
            'count'   => count(array_filter($evaluations, fn($e) => $e['status'] !== 'draft')),
            'computedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    private static function assertCalculable(array $evaluation): void
    {
        if ($evaluation['status'] === 'draft' || !self::isComplete($evaluation, Specialization::all(), Criterion::all())) {
            throw new \DSS\HttpException('This evaluation does not contain a complete score matrix.', 422);
        }
    }

    private static function isComplete(array $evaluation, array $specializations, array $criteria): bool
    {
        if (empty($evaluation['scores'])) return false;
        foreach ($evaluation['scores'] as $specScores) {
            if (!is_array($specScores)) return false;
            foreach ($criteria as $criterion) {
                if (!array_key_exists($criterion['id'], $specScores)) return false;
            }
        }
        foreach ($specializations as $spec) {
            if (isset($evaluation['scores'][$spec['id']])) continue;
            // Existing evaluations may predate a newly added alternative. They
            // remain calculable over their own alternatives.
        }
        return true;
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
