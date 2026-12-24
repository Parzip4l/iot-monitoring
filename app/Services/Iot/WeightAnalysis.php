<?php

namespace App\Services\Iot;

/** Perhitungan dari satu hasil penimbangan. Semua nilai memakai satuan asli dari alat. */
final class WeightAnalysis
{
    /**
     * @param  array<string, float|int>  $loads
     * @param  array<string, float|int>|null  $previous  hasil sebelumnya dari alat yang sama
     */
    public static function build(array $loads, ?array $previous = null): array
    {
        $avg = array_sum($loads) / count($loads);
        $numbers = array_unique(array_map(fn($k) => (int) substr($k, 1), array_keys($loads)));
        sort($numbers);

        $point = function (string $key) use ($loads, $previous, $avg) {
            $v = (float) $loads[$key];

            return [
                'key'       => $key,
                'value'     => $v,
                'deviation' => $avg > 0 ? ($v - $avg) / $avg * 100 : 0.0,
                'change'    => isset($previous[$key]) ? $v - $previous[$key] : null,
            ];
        };

        $axles = [];
        $left = $right = 0.0;
        foreach ($numbers as $n) {
            $l = $point("L{$n}");
            $r = $point("R{$n}");
            $sum = $l['value'] + $r['value'];
            $left += $l['value'];
            $right += $r['value'];
            $axles[] = [
                'n' => $n, 'left' => $l, 'right' => $r, 'total' => $sum,
                'diff' => $l['value'] - $r['value'],
                // Selisih kiri-kanan terhadap jumlah titik itu. Positif = kiri lebih berat.
                'diff_pct' => $sum > 0 ? ($l['value'] - $r['value']) / $sum * 100 : 0.0,
            ];
        }

        $total = $left + $right;
        $points = collect($axles)->flatMap(fn($a) => [$a['left'], $a['right']]);

        return [
            'axles'     => $axles,
            'total'     => $total,
            'average'   => $avg,
            'left'      => $left,
            'right'     => $right,
            'left_pct'  => $total > 0 ? $left / $total * 100 : 0.0,
            'right_pct' => $total > 0 ? $right / $total * 100 : 0.0,
            'farthest'  => $points->sortByDesc(fn($p) => abs($p['deviation']))->first(),
            'widest'    => collect($axles)->sortByDesc(fn($a) => abs($a['diff_pct']))->first(),
            'total_change' => $previous ? $total - array_sum($previous) : null,
        ];
    }
}
