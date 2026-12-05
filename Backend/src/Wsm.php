<?php
namespace DSS;

/**
 * Weighted Sum Model (WSM) — authoritative server-side calculation.
 *
 * This is the canonical implementation. The frontend keeps a presentation-only
 * copy in `js/wsm.js` so the prototype can render results offline; once the
 * backend is in use it becomes the source of truth.
 *
 *   maximise: normalised = score / max(scores across alternatives)
 *   minimise: normalised = min(scores across alternatives) / score
 *   weighted: w = normalised * criterionWeight
 *   final:    S = Σ(w)
 *
 * Ties: alternatives within `EPS` of the highest S share rank 1; in that case
 * `recommendation.unique` is `false` and no single winner is reported.
 */
final class Wsm
{
    public const EPS = 1e-6;
    public const METHOD = 'WSM';

    /**
     * Compute a full WSM result for a single evaluation.
     *
     * @param array $evaluation  evaluation row + associated score map
     * @param array $criteria    list of criteria (id, code, name, type, weight)
     * @param array $specializations list of alternatives (id, code, name, icon, color)
     * @return array WSM result as documented in API_INTEGRATION.md
     */
    public static function compute(array $evaluation, array $criteria, array $specializations): array
    {
        $scores = $evaluation['scores'] ?? [];

        // Filter alternatives to those that actually have a score row.
        $alts = array_values(array_filter($specializations, fn($s) => isset($scores[$s['id']])));

        // Compute extrema per criterion.
        $extrema = [];
        foreach ($criteria as $c) {
            $values = [];
            foreach ($alts as $alt) {
                $values[] = self::num($scores[$alt['id']][$c['id']] ?? 0);
            }
            $extrema[$c['id']] = [
                'max' => $values ? max($values) : 0,
                'min' => $values ? min($values) : 0,
            ];
        }

        // Build per-alternative rows.
        $rows = [];
        foreach ($alts as $alt) {
            $raw = []; $norm = []; $w = []; $final = 0.0;
            foreach ($criteria as $c) {
                $value = self::num($scores[$alt['id']][$c['id']] ?? 0);
                $raw[$c['id']] = $value;
                if ($c['type'] === 'minimize') {
                    $mn = $extrema[$c['id']]['min'];
                    $n = $value > 0 ? $mn / $value : ($mn === 0 ? 1 : 0);
                } else {
                    $mx = $extrema[$c['id']]['max'];
                    $n = $mx > 0 ? $value / $mx : 0;
                }
                $n = max(0.0, min(1.0, $n));
                $norm[$c['id']] = self::r4($n);
                $wVal = $n * self::num($c['weight']);
                $w[$c['id']] = self::r6($wVal);
                $final += $wVal;
            }
            $rows[] = [
                'id'         => $alt['id'],
                'code'       => $alt['code'] ?? $alt['id'],
                'name'       => $alt['name'],
                'icon'       => $alt['icon'] ?? null,
                'color'      => $alt['color'] ?? null,
                'predefined' => (bool) ($alt['predefined'] ?? false),
                'raw'        => $raw,
                'normalized' => $norm,
                'weighted'   => $w,
                'final'      => self::r6($final),
                'percent'    => self::r2($final * 100),
            ];
        }

        // Sort by final desc, then by code asc (stable tie-breaker).
        usort($rows, function ($a, $b) {
            return $b['final'] <=> $a['final']
                ?: strcmp((string)($a['code'] ?? ''), (string)($b['code'] ?? ''));
        });

        $highest = $rows ? $rows[0]['final'] : 0.0;
        $topRows = array_values(array_filter($rows, fn($r) => abs($r['final'] - $highest) < self::EPS));
        $hasTie = count($topRows) > 1;

        foreach ($rows as $i => &$r) {
            $isTop = abs($r['final'] - $highest) < self::EPS;
            $r['rank']     = ($hasTie && $isTop) ? 1 : ($i + 1);
            $r['isWinner'] = !$hasTie && $i === 0;
            $r['isTied']   = $hasTie && $r['rank'] === 1;
        }
        unset($r);

        return [
            'method'         => self::METHOD,
            'evaluationId'   => $evaluation['id'],
            'evaluationLabel'=> $evaluation['label'] ?? 'Evaluation',
            'studentId'      => $evaluation['student_id'] ?? $evaluation['studentId'] ?? null,
            'criteria'       => array_map(fn($c) => [
                'id'      => $c['id'],
                'code'    => $c['code'] ?? $c['id'],
                'name'    => $c['name'],
                'type'    => $c['type'],
                'weight'  => self::num($c['weight']),
            ], $criteria),
            'rows'           => $rows,
            'ranking'        => $rows,
            'best'           => $rows[0] ?? null,
            'tie' => [
                'hasTie'  => $hasTie,
                'ids'     => array_map(fn($r) => $r['id'], $topRows),
                'names'   => array_map(fn($r) => $r['name'], $topRows),
                'message' => $hasTie
                    ? sprintf(
                        'Tie detected: %d alternatives share the highest score (%.2f/100). No unique recommendation can be issued.',
                        count($topRows),
                        $highest * 100
                    )
                    : 'No tie detected — a single highest-scoring alternative exists.',
            ],
            'recommendation' => [
                'unique' => !$hasTie,
                'id'     => $hasTie ? null : ($rows[0]['id']   ?? null),
                'name'   => $hasTie ? null : ($rows[0]['name'] ?? null),
                'ids'    => array_map(fn($r) => $r['id'],   $topRows),
                'names'  => array_map(fn($r) => $r['name'], $topRows),
            ],
            'computedAt'     => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    private static function num($v): float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        return 0.0;
    }
    private static function r2(float $v): float { return round($v, 2); }
    private static function r4(float $v): float { return round($v, 4); }
    private static function r6(float $v): float { return round($v, 6); }
}
