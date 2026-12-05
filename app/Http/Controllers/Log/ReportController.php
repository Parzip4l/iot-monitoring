<?php

namespace App\Http\Controllers\Log;

use App\Http\Controllers\Controller;
use App\Services\Iot\ReportSummary;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Laporan harian & bulanan dalam bentuk ringkasan eksekutif. */
class ReportController extends Controller
{
    private const LABELS = ['temperature' => 'Suhu', 'humidity' => 'Kelembapan', 'noise' => 'Kebisingan', 'voltage' => 'Tegangan'];

    public function daily(Request $request, ReportSummary $summary)
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $day   = $request->filled('date') ? Carbon::parse($request->date)->startOfDay() : today();
        $start = $day->copy();
        $end   = $day->copy()->addDay();
        $data  = $summary->build($start, $end, 'hour');

        return view('pages.reports.summary', [
            'type'     => 'daily',
            'title'    => 'Laporan Harian',
            'label'    => $day->translatedFormat('l, j F Y'),
            'value'    => $day->toDateString(),
            'prevUrl'  => route('reports.daily', ['date' => $day->copy()->subDay()->toDateString()]),
            'nextUrl'  => $day->lt(today()) ? route('reports.daily', ['date' => $day->copy()->addDay()->toDateString()]) : null,
            'csvUrl'   => route('reports.daily.download', ['date' => $day->toDateString()]),
            'data'     => $data,
            'headline' => $this->headline($data, $day->isToday() ? 'hari ini' : 'pada hari itu', 'hari sebelumnya'),
        ]);
    }

    public function monthly(Request $request, ReportSummary $summary)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month = $request->filled('month') ? Carbon::createFromFormat('Y-m', $request->month)->startOfMonth() : today()->startOfMonth();
        $start = $month->copy();
        $end   = $month->copy()->addMonth();
        $data  = $summary->build($start, $end, 'day');

        return view('pages.reports.summary', [
            'type'     => 'monthly',
            'title'    => 'Laporan Bulanan',
            'label'    => $month->translatedFormat('F Y'),
            'value'    => $month->format('Y-m'),
            'prevUrl'  => route('reports.monthly', ['month' => $month->copy()->subMonth()->format('Y-m')]),
            'nextUrl'  => $month->lt(today()->startOfMonth()) ? route('reports.monthly', ['month' => $month->copy()->addMonth()->format('Y-m')]) : null,
            'csvUrl'   => route('reports.monthly.download', ['month' => $month->format('Y-m')]),
            'data'     => $data,
            'headline' => $this->headline($data, $month->isSameMonth(today()) ? 'bulan ini' : 'pada bulan itu', 'bulan sebelumnya'),
        ]);
    }

    /** Kalimat ringkasan yang bisa langsung dibaca pimpinan (tanpa perlu membaca grafik). */
    private function headline(array $d, string $when, string $prevLabel): array
    {
        $fmt = fn($n, $dec = 1) => number_format((float) $n, $dec, ',', '.');
        $lines = [];

        $dev = $d['devices'];
        $lines[] = $dev['total'] === 0
            ? 'Belum ada sensor terdaftar.'
            : ($dev['active'] === $dev['total']
                ? "Semua {$dev['total']} sensor mengirim data {$when}."
                : "{$dev['active']} dari {$dev['total']} sensor mengirim data {$when}. ".($dev['total'] - $dev['active']).' sensor tidak mengirim data sama sekali.');

        $a = $d['anomalies'];
        if ($a['total'] === 0) {
            $lines[] = 'Tidak ada nilai di luar batas maupun sensor offline.';
        } else {
            $parts = [];
            if ($a['threshold'] > 0) {
                $top = collect($a['by_sensor'])->sortDesc()->keys()->first();
                $parts[] = "{$a['threshold']} kejadian nilai di luar batas (terbanyak ".strtolower(self::LABELS[$top]).')';
            }
            if ($a['offline'] > 0) {
                $parts[] = "{$a['offline']} kejadian sensor offline";
            }
            $text = 'Tercatat '.implode(' dan ', $parts).'.';
            if ($a['total_prev'] > 0) {
                $diff = ($a['total'] - $a['total_prev']) / $a['total_prev'] * 100;
                $text .= abs($diff) < 1 ? " Jumlahnya sama dengan {$prevLabel}." : ' Jumlahnya '.($diff > 0 ? 'naik' : 'turun').' '.$fmt(abs($diff), 0)."% dibanding {$prevLabel}.";
            }
            $lines[] = $text;
        }

        $m = $d['metrics'];
        if ($m['temperature']['avg'] !== null) {
            $line = "Suhu rata-rata {$fmt($m['temperature']['avg'])} °C (tertinggi {$fmt($m['temperature']['max'])} °C), kelembapan {$fmt($m['humidity']['avg'])} %, kebisingan {$fmt($m['noise']['avg'])} dB.";
            if ($m['voltage']['avg'] !== null) {
                $line .= " Tegangan rata-rata {$fmt($m['voltage']['avg'])} V ({$fmt($m['voltage']['min'])}–{$fmt($m['voltage']['max'])} V).";
            }
            $lines[] = $line;
        } else {
            $lines[] = 'Tidak ada data sensor yang tersimpan pada periode ini.';
        }

        return $lines;
    }
}
