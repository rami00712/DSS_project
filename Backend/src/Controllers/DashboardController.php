<?php
namespace DSS\Controllers;

use DSS\Database;
use DSS\Models\Activity;
use DSS\Models\Criterion;
use DSS\Models\Evaluation;
use DSS\Models\Specialization;
use DSS\Models\Student;
use DSS\Response;
use DSS\Wsm;

/**
 * Dashboard summary — counts, latest recommendation, aggregated ranking,
 * best-performing specialization and recent activity feed.
 */
final class DashboardController
{
    public function index(): void
    {
        $students        = Student::all();
        $specializations = Specialization::all();
        $criteria        = Criterion::all();
        $evaluations     = Evaluation::all();

        $activeCount = count(array_filter($students, fn($s) => ($s['status'] ?? 'active') === 'active'));
        $predefCount = count(array_filter($specializations, fn($s) => $s['predefined']));
        $minCount    = count(array_filter($criteria, fn($c) => $c['type'] === 'minimize'));

        // Average final WSM score per specialization across all evaluations.
        $totals = [];
        foreach ($specializations as $s) { $totals[$s['id']] = ['sum' => 0.0, 'n' => 0]; }
        $latest = null; $latestWsm = null;
        foreach ($evaluations as $ev) {
            if ($ev['status'] === 'draft') continue;
            $wsm = Wsm::compute($ev, $criteria, $specializations);
            if ($latest === null || strtotime($ev['createdAt']) > strtotime($latest['createdAt'])) {
                $latest = $ev;
                $latestWsm = $wsm;
            }
            foreach ($wsm['rows'] as $row) {
                $totals[$row['id']]['sum'] += (float) $row['final'];
                $totals[$row['id']]['n']   += 1;
            }
        }

        $aggregateRows = array_map(function ($s) use ($totals) {
            $avg = $totals[$s['id']]['n'] > 0 ? $totals[$s['id']]['sum'] / $totals[$s['id']]['n'] : 0.0;
            return [
                'id'       => $s['id'],
                'code'     => $s['code'],
                'name'     => $s['name'],
                'icon'     => $s['icon'],
                'color'    => $s['color'],
                'final'    => round($avg, 6),
                'percent'  => round($avg * 100, 2),
            ];
        }, $specializations);

        usort($aggregateRows, fn($a, $b) => $b['final'] <=> $a['final']);
        $highest = $aggregateRows ? $aggregateRows[0]['final'] : 0.0;
        $topRows = array_values(array_filter($aggregateRows, fn($r) => abs($r['final'] - $highest) < Wsm::EPS));
        $hasAggregateTie = count($topRows) > 1;
        foreach ($aggregateRows as $i => &$r) {
            $r['rank'] = $hasAggregateTie && abs($r['final'] - $highest) < Wsm::EPS ? 1 : $i + 1;
            $r['isTied'] = $hasAggregateTie && $r['rank'] === 1;
            $r['isWinner'] = !$hasAggregateTie && $i === 0;
        }
        unset($r);

        $best = $aggregateRows[0] ?? null;
        $bestSpecialization = $best ? Specialization::find($best['id']) : null;

        $latestRecommendation = null;
        if ($latest && $latestWsm) {
            $latestRecommendation = [
                'evaluationId' => $latest['id'],
                'unique'       => $latestWsm['recommendation']['unique'],
                'name'         => $latestWsm['recommendation']['name'],
                'id'           => $latestWsm['recommendation']['id'],
                'score'        => $latestWsm['best'] ? (float) $latestWsm['best']['final'] : 0.0,
                'tie'          => $latestWsm['tie']['hasTie'],
                'tiedNames'    => $latestWsm['tie']['names'],
                'tiedIds'      => $latestWsm['tie']['ids'],
            ];
        }

        Response::json([
            'totals' => [
                'students'        => count($students),
                'specializations' => count($specializations),
                'criteria'        => count($criteria),
                'evaluations'     => count($evaluations),
                'activeStudents'  => $activeCount,
                'predefinedSpecs' => $predefCount,
                'minimizedCriteria' => $minCount,
            ],
            'latestRecommendation' => $latestRecommendation,
            'bestSpecialization'   => $best ? [
                'id'    => $best['id'],
                'name'  => $best['name'],
                'score' => $best['final'],
            ] : null,
            'ranking'  => $aggregateRows,
            'aggregateTie' => ['hasTie' => $hasAggregateTie, 'ids' => array_column($topRows, 'id')],
            'activity' => Activity::recent(5),
        ]);
    }
}
