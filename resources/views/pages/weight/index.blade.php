@extends('layouts.master')
@section('title', 'Penimbangan Kereta')
@section('css')
    <link href="{{ URL::asset('build/libs/apexcharts/apexcharts.css') }}" rel="stylesheet" type="text/css" />
    <style>
        .wt { --line:var(--bs-border-color); --mut:var(--bs-secondary-color); --surf:var(--bs-card-bg, #fff); }
        .wt .num { font-variant-numeric:tabular-nums; }
        .wt .card { border:1px solid var(--line); box-shadow:0 1px 2px rgba(16,24,40,.04); border-radius:12px; margin-bottom:20px; }
        .wt .card-body { padding:20px; }
        .wt h5.sec { font-size:15px; font-weight:600; margin:0; }
        .wt .sec-sub { color:var(--mut); font-size:12.5px; margin:2px 0 0; }

        .wt .wt-head { display:flex; flex-direction:row; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:14px 20px; padding:18px 20px; }
        .wt-eyebrow { font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#E76325; }
        .wt-head h2 { font-size:24px; font-weight:600; letter-spacing:-.015em; margin:4px 0 0; }
        .wt-head .src { color:var(--mut); font-size:13px; margin:4px 0 0; }
        .wt-tools { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
        .wt-tools select { width:auto; height:38px; font-size:13.5px; }
        .wt-tools .btn { height:38px; display:inline-flex; align-items:center; gap:6px; font-size:13.5px; font-weight:500; }

        .wt .wt-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:1px; background:var(--line); overflow:hidden; }
        .wt-kpi { padding:18px 20px; min-width:0; background:var(--surf); }
        .wt-kpi p { margin:0; color:var(--mut); font-size:13px; }
        .wt-kpi .v { font-size:28px; font-weight:600; letter-spacing:-.02em; margin:6px 0 2px; line-height:1.1; white-space:nowrap; }
        .wt-kpi .v small { font-size:14px; font-weight:500; color:var(--mut); margin-left:3px; letter-spacing:0; }
        .wt-kpi .meta { font-size:12.5px; color:var(--mut); }

        /* Denah: badan kereta dilihat dari atas, tiap kolom satu titik ukur */
        .wt-plan { display:flex; align-items:stretch; gap:12px; margin-top:18px; }
        .wt-sides { display:grid; grid-template-rows:1fr 34px 1fr; font-size:12.5px; font-weight:600; color:var(--mut); }
        .wt-sides span { display:flex; align-items:center; }
        .wt-body { flex:1; min-width:0; display:grid; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); gap:10px; border:2px solid var(--line); border-radius:28px; padding:14px 22px; }
        .wt-axle { display:grid; grid-template-rows:1fr 34px 1fr; min-width:0; }
        .wt-axle .no { display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:600; color:var(--mut); position:relative; }
        .wt-axle .no::before { content:""; position:absolute; top:0; bottom:0; left:50%; border-left:2px solid var(--line); }
        .wt-axle .no span { position:relative; background:var(--surf); border:1px solid var(--line); border-radius:999px; min-width:24px; height:22px; display:grid; place-items:center; }
        .wt-cell { border:1px solid var(--line); border-radius:10px; padding:12px 6px; text-align:center; min-width:0; color:#1f2937; }
        .wt-cell b { display:block; font-size:19px; font-weight:600; letter-spacing:-.01em; line-height:1.2; }
        .wt-cell small { font-size:12.5px; }
        .wt-cell .k { display:block; font-size:12px; font-weight:600; opacity:.75; }
        .wt-cell.is-max { border:2px solid #1f2937; }
        .wt-scale { display:flex; align-items:center; gap:8px; font-size:12.5px; color:var(--mut); }
        .wt-scale i { width:110px; height:10px; border-radius:5px; border:1px solid var(--line); background:linear-gradient(90deg, rgb(243,160,110), #fff, rgb(125,178,240)); }
        .wt-note { display:flex; gap:10px; align-items:flex-start; margin:18px 0 0; font-size:14px; line-height:1.55; }
        .wt-note i { color:#E76325; font-size:18px; line-height:1.3; }

        .wt-table { font-size:13.5px; margin:0; --bs-table-bg:transparent; }
        .wt-table thead th { font-size:12px; font-weight:600; color:var(--mut); background:transparent; border-top:0; border-bottom:1px solid var(--line) !important; white-space:nowrap; }
        .wt .wt-table.table > tbody > tr > td { background-color:transparent; border-color:var(--line); vertical-align:middle; }
        .wt-table .n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .wt-table .muted { color:var(--mut); }
        .wt-table tr.cur td { font-weight:600; }
        .wt-hist { max-height:330px; overflow:auto; }
        .wt-raw summary { font-size:13.5px; font-weight:600; cursor:pointer; }
        .wt-raw code { display:block; margin-top:10px; font-size:12.5px; word-break:break-all; color:inherit; border:1px solid var(--line); border-radius:8px; padding:12px; }
        .wt-empty { text-align:center; padding:56px 20px !important; color:var(--mut); }
        .wt-empty i { font-size:36px; display:block; margin-bottom:8px; }
        .wt-empty h5 { font-size:16px; font-weight:600; color:var(--bs-body-color); }

        @media (min-width:1200px) { .wt .wt-eq { height:calc(100% - 20px); } }
        @media (max-width:767.98px) {
            .wt .wt-head, .wt .card-body { padding:16px; }
            .wt-head h2 { font-size:20px; }
            .wt-tools { width:100%; }
            .wt-tools select { flex:1 1 100%; }
            .wt .wt-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); }
            .wt-kpi { padding:14px; }
            .wt-kpi .v { font-size:22px; }
            /* Denah diputar: kereta memanjang ke bawah */
            .wt-plan { flex-direction:column; gap:6px; }
            .wt-sides { grid-template-rows:none; grid-template-columns:1fr 34px 1fr; padding:0 16px; }
            .wt-sides span { justify-content:center; }
            .wt-body { grid-auto-flow:row; grid-auto-columns:auto; padding:18px 14px; }
            .wt-axle { grid-template-rows:none; grid-template-columns:1fr 34px 1fr; }
            .wt-axle .no::before { top:50%; bottom:auto; left:0; right:0; border-left:0; border-top:2px solid var(--line); }
        }
        @media print {
            .topnav, #page-topbar, footer, .footer, .wt-tools, .page-title-box, .wt-del { display:none !important; }
            .page-content { padding:0 !important; margin:0 !important; }
            .wt .card { box-shadow:none; break-inside:avoid; }
            .wt-cell, .wt-scale i { print-color-adjust:exact; -webkit-print-color-adjust:exact; }
        }
    </style>
@endsection
@section('content')
@php
    $fmt = function ($n, $dec = null) {
        $dec ??= fmod((float) $n, 1.0) === 0.0 ? 0 : 1;
        return number_format((float) $n, $dec, ',', '.');
    };
    $signed = fn($n, $dec = null) => round((float) $n, $dec ?? 1) == 0 ? '0' : ($n > 0 ? '+' : '−').$fmt(abs($n), $dec);
    // Oranye = lebih ringan dari rata-rata, biru = lebih berat. Warna penuh pada simpangan 10%.
    $tint = function ($dev) {
        $t = min(1, abs($dev) / 10);
        [$r, $g, $b] = $dev < 0 ? [243, 160, 110] : [125, 178, 240];
        return sprintf('rgb(%d,%d,%d)', 255 - (255 - $r) * $t, 255 - (255 - $g) * $t, 255 - (255 - $b) * $t);
    };
@endphp
<x-breadcrub pagetitle="LRTJ" subtitle="Penimbangan" title="Penimbangan Kereta" />

<div class="container-fluid wt">
  <div class="page-content-wrapper">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if (! $current)
        <div class="card">
            <div class="card-body wt-empty">
                <i class="mdi mdi-scale-balance"></i>
                <h5>Belum ada data penimbangan</h5>
                <p class="mb-0">Hasil akan muncul di sini setelah alat di depo mengirim data ke topic sensor/weight.</p>
            </div>
        </div>
    @else
    <div class="card wt-head">
        <div>
            <div class="wt-eyebrow">Penimbangan depo · Kereta kosong</div>
            <h2>{{ $current->device_id }}</h2>
            <p class="src">Diukur {{ $current->measured_at->translatedFormat('l, j F Y, H:i:s') }} WIB</p>
        </div>
        <div class="wt-tools">
            <form method="get" style="display:contents">
                <select name="device" class="form-select" aria-label="Pilih alat" onchange="this.form.submit()">
                    @foreach ($devices as $d)
                        <option value="{{ $d }}" @selected($d === $device)>{{ $d }}</option>
                    @endforeach
                </select>
            </form>
            <form method="get" style="display:contents">
                <input type="hidden" name="device" value="{{ $device }}">
                <select name="id" class="form-select" aria-label="Pilih pengukuran" onchange="this.form.submit()">
                    @foreach ($history as $m)
                        <option value="{{ $m->id }}" @selected($m->id === $current->id)>{{ $m->measured_at->translatedFormat('j M Y, H:i:s') }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('weight.download', ['device' => $device]) }}" class="btn btn-light border"><i class="mdi mdi-download-outline"></i> Unduh CSV</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><i class="mdi mdi-printer"></i> Cetak</button>
        </div>
    </div>

    <div class="card wt-kpis">
        <div class="wt-kpi">
            <p>Total</p>
            <div class="v num">{{ $fmt($a['total']) }}<small>{{ $unit }}</small></div>
            <div class="meta num">{{ $a['total_change'] === null ? 'Pengukuran pertama' : $signed($a['total_change']).' dari pengukuran sebelumnya' }}</div>
        </div>
        <div class="wt-kpi">
            <p>Rata-rata per titik</p>
            <div class="v num">{{ $fmt($a['average'], 0) }}<small>{{ $unit }}</small></div>
            <div class="meta num">{{ count($current->loads) }} titik ukur</div>
        </div>
        <div class="wt-kpi">
            <p>Sisi kiri</p>
            <div class="v num">{{ $fmt($a['left_pct'], 1) }}<small>%</small></div>
            <div class="meta num">{{ $fmt($a['left']) }} {{ $unit }}</div>
        </div>
        <div class="wt-kpi">
            <p>Sisi kanan</p>
            <div class="v num">{{ $fmt($a['right_pct'], 1) }}<small>%</small></div>
            <div class="meta num">{{ $fmt($a['right']) }} {{ $unit }}</div>
        </div>
    </div>

    {{-- Denah beban --}}
    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <h5 class="sec">Sebaran beban</h5>
                    <p class="sec-sub">Kereta dilihat dari atas. Persentase menunjukkan selisih terhadap rata-rata semua titik.</p>
                </div>
                <div class="wt-scale"><span>Lebih ringan</span><i></i><span>Lebih berat</span></div>
            </div>
            <div class="wt-plan">
                <div class="wt-sides"><span>Kiri</span><span></span><span>Kanan</span></div>
                <div class="wt-body">
                    @foreach ($a['axles'] as $x)
                        <div class="wt-axle">
                            @foreach (['left', 'right'] as $side)
                                @php $p = $x[$side]; @endphp
                                <div class="wt-cell num {{ $p['key'] === $a['farthest']['key'] && abs($p['deviation']) >= 0.05 ? 'is-max' : '' }}" style="background:{{ $tint($p['deviation']) }}">
                                    <span class="k">{{ $p['key'] }}</span>
                                    <b>{{ $fmt($p['value']) }}</b>
                                    <small>{{ $signed($p['deviation'], 1) }}%</small>
                                </div>
                                @if ($side === 'left')
                                    <div class="no"><span>{{ $x['n'] }}</span></div>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @if (abs($a['farthest']['deviation']) >= 0.05)
                <p class="wt-note"><i class="mdi mdi-information-outline"></i>
                    <span>Titik <b>{{ $a['farthest']['key'] }}</b> paling jauh dari rata-rata: {{ $fmt(abs($a['farthest']['deviation']), 1) }}% lebih {{ $a['farthest']['deviation'] < 0 ? 'ringan' : 'berat' }}.
                    Selisih kiri dan kanan terbesar ada di titik <b>{{ $a['widest']['n'] }}</b>, sisi {{ $a['widest']['diff'] < 0 ? 'kanan' : 'kiri' }} lebih berat {{ $fmt(abs($a['widest']['diff'])) }}{{ $unit ? ' '.$unit : '' }}.</span>
                </p>
            @endif
        </div>
    </div>

    <div class="row">
        <div class="col-xl-6">
            <div class="card wt-eq">
                <div class="card-body">
                    <h5 class="sec">Keseimbangan kiri dan kanan</h5>
                    <p class="sec-sub">Selisih kiri dan kanan terhadap beban di titik yang sama.</p>
                    <div id="wt-balance"></div>
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card wt-eq">
                <div class="card-body">
                    <h5 class="sec">Rincian per titik</h5>
                    <p class="sec-sub mb-2">Perubahan dihitung dari pengukuran sebelumnya{{ $previous ? ', '.$previous->measured_at->translatedFormat('j M Y, H:i') : '' }}.</p>
                    <div class="table-responsive">
                        <table class="table wt-table">
                            <thead><tr><th>Titik</th><th class="n">Kiri</th><th class="n">Kanan</th><th class="n">Jumlah</th><th class="n">Selisih</th>@if ($previous)<th class="n">Perubahan kiri</th><th class="n">Perubahan kanan</th>@endif</tr></thead>
                            <tbody>
                                @foreach ($a['axles'] as $x)
                                    <tr>
                                        <td class="fw-semibold">{{ $x['n'] }}</td>
                                        <td class="n">{{ $fmt($x['left']['value']) }}</td>
                                        <td class="n">{{ $fmt($x['right']['value']) }}</td>
                                        <td class="n">{{ $fmt($x['total']) }}</td>
                                        <td class="n">{{ $fmt(abs($x['diff'])) }}</td>
                                        @if ($previous)
                                            @foreach (['left', 'right'] as $side)
                                                <td class="n muted">{{ $x[$side]['change'] === null ? '–' : $signed($x[$side]['change']) }}</td>
                                            @endforeach
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5 class="sec">Riwayat pengukuran</h5>
            <p class="sec-sub mb-2">{{ $history->count() }} pengukuran terakhir dari {{ $device }}.</p>
            @if ($history->count() > 1)
                <div id="wt-history"></div>
            @endif
            <div class="table-responsive wt-hist">
                <table class="table wt-table">
                    <thead><tr><th>Waktu ukur</th><th class="n">Total</th><th class="n">Kiri</th><th class="n">Kanan</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($history as $m)
                            @php $s = \App\Services\Iot\WeightAnalysis::build($m->loads); @endphp
                            <tr class="{{ $m->id === $current->id ? 'cur' : '' }}">
                                <td><a href="{{ route('weight.index', ['device' => $device, 'id' => $m->id]) }}">{{ $m->measured_at->translatedFormat('j M Y, H:i:s') }}</a></td>
                                <td class="n">{{ $fmt($s['total']) }}</td>
                                <td class="n">{{ $fmt($s['left_pct'], 1) }}%</td>
                                <td class="n">{{ $fmt($s['right_pct'], 1) }}%</td>
                                <td class="n wt-del">
                                    <form method="post" action="{{ route('weight.destroy', $m) }}" onsubmit="return confirm('Hapus pengukuran ini? Data tidak bisa dikembalikan.')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link text-danger p-0" aria-label="Hapus pengukuran {{ $m->measured_at }}"><i class="mdi mdi-trash-can-outline"></i> Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <details class="wt-raw"><summary>Data mentah dari alat</summary><code>{{ $current->payload }}</code></details>
        </div>
    </div>
    @endif
  </div>
</div>
@endsection
@section('scripts')
@if ($current)
    @php
        $axleData = collect($a['axles'])->map(fn($x) => ['n' => $x['n'], 'l' => $x['left']['value'], 'r' => $x['right']['value'], 'p' => round($x['diff_pct'], 2)]);
        $historyData = $history->reverse()->values()->map(fn($m) => ['t' => $m->measured_at->translatedFormat('j M, H:i'), 'v' => array_sum($m->loads)]);
        $unitSuffix = $unit ? ' '.$unit : '';
    @endphp
    <script>
    (function () {
        const AXLES = @json($axleData);
        const HIST = @json($historyData);
        const css = getComputedStyle(document.documentElement);
        const muted = (css.getPropertyValue('--bs-secondary-color') || '#6b7280').trim();
        const grid = (css.getPropertyValue('--bs-border-color') || '#e5e7eb').trim();
        const nf = (v, d = 0) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
        const base = { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: muted, animations: { enabled: false } };

        // Skala simetris, minimal ±2%, supaya selisih kecil tidak terlihat dramatis.
        const lim = Math.max(2, Math.ceil(Math.max(...AXLES.map(a => Math.abs(a.p))) * 1.25));
        new ApexCharts(document.getElementById('wt-balance'), {
            chart: { ...base, type: 'bar', height: 60 + AXLES.length * 42 },
            series: [{ name: 'Selisih', data: AXLES.map(a => ({ x: 'Titik ' + a.n, y: -a.p })) }],
            plotOptions: { bar: { horizontal: true, barHeight: '46%', borderRadius: 4, borderRadiusApplication: 'end' } },
            colors: ['#475569'],
            dataLabels: { enabled: false },
            grid: { borderColor: grid, strokeDashArray: 3, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            annotations: { xaxis: [{ x: 0, borderColor: muted, strokeDashArray: 0 }] },
            xaxis: { min: -lim, max: lim, tickAmount: 4, axisBorder: { show: false }, axisTicks: { show: false },
                title: { text: '← Kiri lebih berat\u00a0\u00a0\u00a0\u00a0|\u00a0\u00a0\u00a0\u00a0Kanan lebih berat →', style: { fontSize: '12px', fontWeight: 500, color: muted } },
                labels: { formatter: v => nf(Math.abs(v), lim % 2 ? 1 : 0) + '%', style: { fontSize: '11px' } } },
            tooltip: { custom: ({ dataPointIndex: i }) => {
                const a = AXLES[i];
                return '<div style="padding:8px 12px;line-height:1.6"><b>Titik ' + a.n + '</b><br>Kiri ' + nf(a.l) + '<br>Kanan ' + nf(a.r) + '<br>Selisih ' + nf(Math.abs(a.p), 1) + '%</div>';
            } },
        }).render();

        const h = document.getElementById('wt-history');
        if (h) new ApexCharts(h, {
            chart: { ...base, type: 'line', height: 220 },
            series: [{ name: 'Total', data: HIST.map(p => p.v) }],
            colors: ['#257de0'], stroke: { width: 2, curve: 'straight' }, markers: { size: HIST.length > 40 ? 0 : 4, strokeColors: '#fff', strokeWidth: 2, hover: { size: 6 } },
            dataLabels: { enabled: false },
            grid: { borderColor: grid, strokeDashArray: 3 },
            xaxis: { categories: HIST.map(p => p.t), tickAmount: Math.min(HIST.length - 1, window.innerWidth < 768 ? 3 : 8), labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
            yaxis: { tickAmount: 4, labels: { formatter: v => nf(v), style: { fontSize: '11px' } } },
            tooltip: { y: { formatter: v => nf(v) + @json($unitSuffix) } },
        }).render();
    })();
    </script>
@endif
@endsection
