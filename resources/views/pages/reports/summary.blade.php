@extends('layouts.master')
@section('title', $title)
@section('css')
    <link href="{{ URL::asset('build/libs/apexcharts/apexcharts.css') }}" rel="stylesheet" type="text/css" />
    <style>
        .rp { --line:var(--bs-border-color); --mut:var(--bs-secondary-color); --bad:#dc2626; --ok:#16a34a; }
        .rp .num { font-variant-numeric:tabular-nums; }
        .rp .card { border:1px solid var(--line); box-shadow:0 1px 2px rgba(16,24,40,.04); border-radius:12px; margin-bottom:20px; }
        .rp .card-body { padding:20px; }
        .rp h5.sec { font-size:15px; font-weight:600; margin:0; }
        .rp .sec-sub { color:var(--mut); font-size:12.5px; margin:2px 0 0; }

        /* Header */
        .rp-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:14px 20px; padding:18px 20px; border:1px solid var(--line); border-radius:12px; background:var(--bs-body-bg); box-shadow:0 1px 2px rgba(16,24,40,.04); margin:4px 0 20px; }
        .rp-head .src { color:var(--mut); font-size:12.5px; margin:4px 0 0; }
        .rp-eyebrow { font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#E76325; }
        .rp-head h2 { font-size:24px; font-weight:600; letter-spacing:-.015em; margin:4px 0 0; }
        .rp-tools { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
        .rp-nav { display:inline-flex; align-items:center; border:1px solid var(--line); border-radius:8px; background:var(--bs-body-bg); }
        .rp-nav a, .rp-nav span.dis { display:grid; place-items:center; width:34px; height:36px; color:inherit; font-size:18px; }
        .rp-nav span.dis { color:var(--mut); opacity:.4; }
        .rp-nav input { border:0; border-left:1px solid var(--line); border-right:1px solid var(--line); border-radius:0; height:36px; width:auto; font-size:14px; box-shadow:none !important; background:transparent; }
        .rp-tools .btn { height:38px; display:inline-flex; align-items:center; gap:6px; font-size:13.5px; font-weight:500; }

        /* Ringkasan */
        .rp-brief { display:grid; grid-template-columns:minmax(0,1fr); gap:0; }
        .rp-brief ol { margin:12px 0 0; padding:0; list-style:none; counter-reset:b; }
        .rp-brief li { counter-increment:b; display:flex; gap:12px; padding:9px 0; font-size:14.5px; line-height:1.55; }
        .rp-brief li + li { border-top:1px dashed var(--line); }
        .rp-brief li::before { content:counter(b); flex:none; width:22px; height:22px; border-radius:50%; background:var(--bs-tertiary-bg); color:var(--mut); font-size:12px; font-weight:600; display:grid; place-items:center; margin-top:1px; }

        /* KPI */
        .rp-kpis { display:grid; grid-template-columns:repeat(5, minmax(0,1fr)); border:1px solid var(--line); border-radius:12px; background:var(--bs-body-bg); margin-bottom:20px; box-shadow:0 1px 2px rgba(16,24,40,.04); }
        .rp-kpi { padding:18px 20px; min-width:0; }
        .rp-kpi + .rp-kpi { border-left:1px solid var(--line); }
        .rp-kpi p { margin:0; color:var(--mut); font-size:13px; display:flex; align-items:center; gap:6px; }
        .rp-kpi p i { font-size:16px; }
        .rp-kpi .v { font-size:28px; font-weight:600; letter-spacing:-.02em; margin:6px 0 2px; line-height:1.1; white-space:nowrap; }
        .rp-kpi .v small { font-size:14px; font-weight:500; color:var(--mut); margin-left:2px; letter-spacing:0; }
        .rp-kpi .meta { font-size:12.5px; color:var(--mut); }
        .rp-delta { display:inline-flex; align-items:center; gap:2px; font-size:12.5px; font-weight:600; margin-top:6px; color:var(--mut); }
        .rp-delta.up-bad, .rp-delta.down-bad { color:var(--bad); }
        .rp-delta.up-good, .rp-delta.down-good { color:var(--ok); }
        .rp-delta span { font-weight:400; color:var(--mut); margin-left:3px; }

        /* Grafik */
        .rp-multi { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:0; }
        .rp-multi > div { padding:4px 16px 0; min-width:0; }
        .rp-multi > div + div { border-left:1px solid var(--line); }
        .rp-multi h6 { font-size:13.5px; font-weight:600; margin:0; display:flex; justify-content:space-between; align-items:baseline; gap:8px; }
        .rp-multi h6 small { font-weight:400; color:var(--mut); font-size:12px; }
        .rp-legend { display:flex; flex-wrap:wrap; gap:6px 18px; font-size:12.5px; color:var(--mut); }
        .rp-legend i { display:inline-block; vertical-align:middle; margin-right:6px; }
        .rp-legend .ln { width:16px; height:2px; background:var(--bs-body-color); }
        .rp-legend .ar { width:14px; height:10px; border-radius:2px; background:rgba(37,125,224,.18); }
        .rp-legend .th { width:16px; border-top:2px dashed #dc2626; }
        .rp-legend .sq { width:10px; height:10px; border-radius:2px; }
        .rp-empty { height:200px; display:grid; place-items:center; color:var(--mut); font-size:13.5px; text-align:center; }

        /* Tabel & daftar */
        .rp-table { font-size:13.5px; margin:0; --bs-table-bg:transparent; }
        .rp-table thead th { font-size:12px; font-weight:600; color:var(--mut); text-transform:uppercase; letter-spacing:.03em; background:var(--bs-tertiary-bg); border:0 !important; white-space:nowrap; }
        .rp .rp-table.table > tbody > tr > td { background-color:transparent; border-color:var(--line); vertical-align:middle; }
        .rp-table .n { text-align:right; font-variant-numeric:tabular-nums; }
        .rp-table .muted { color:var(--mut); }
        .rp-cnt { display:inline-block; min-width:28px; text-align:center; border-radius:999px; padding:2px 8px; font-weight:600; font-size:12.5px; }
        .rp-cnt.bad { color:#dc2626; background:rgba(220,38,38,.09); }
        .rp-cnt.off { color:#4b5563; background:rgba(107,114,128,.14); }
        .rp-cnt.zero { color:var(--mut); }
        .rp-act { display:flex; align-items:center; gap:8px; }
        .rp-act .bar { flex:1; max-width:80px; height:6px; border-radius:3px; background:var(--bs-tertiary-bg); overflow:hidden; }
        .rp-act .bar i { display:block; height:100%; background:#257de0; border-radius:3px; }

        .rp-list { list-style:none; margin:0; padding:0; }
        .rp-list li { display:flex; gap:12px; align-items:flex-start; padding:11px 0; font-size:13.5px; }
        .rp-list li + li { border-top:1px solid var(--line); }
        .rp-list .rank { flex:none; width:22px; color:var(--mut); font-weight:600; font-variant-numeric:tabular-nums; }
        .rp-list .main { flex:1; min-width:0; }
        .rp-list .main b { font-weight:600; display:block; }
        .rp-list .main small { color:var(--mut); font-size:12px; }
        .rp-list .side { flex:none; text-align:right; display:flex; gap:6px; }
        .rp-dot { flex:none; width:8px; height:8px; border-radius:50%; margin-top:6px; }
        .rp-dot.threshold { background:#dc2626; }
        .rp-dot.offline { background:#6b7280; }
        .rp-time { flex:none; color:var(--mut); font-size:12px; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .rp-clear { display:flex; gap:10px; align-items:center; padding:14px; border-radius:10px; background:rgba(22,163,74,.08); color:var(--ok); font-size:14px; font-weight:500; margin-top:12px; }
        @media (min-width:1200px) { .rp .rp-eq { height:calc(100% - 20px); } }

        @media (max-width:1199.98px) {
            .rp-kpis { grid-template-columns:repeat(3, minmax(0,1fr)); }
            .rp-kpi:nth-child(4) { border-left:0; }
            .rp-kpi:nth-child(n+4) { border-top:1px solid var(--line); }
        }
        @media (max-width:991.98px) {
            .rp-multi { grid-template-columns:minmax(0,1fr); }
            .rp-multi > div + div { border-left:0; border-top:1px solid var(--line); padding-top:16px; margin-top:8px; }
        }
        @media (max-width:767.98px) {
            .rp-head h2 { font-size:20px; }
            .rp-head { padding:16px; }
            .rp-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); }
            .rp-kpi { padding:14px; }
            .rp-kpi + .rp-kpi { border-left:0; }
            .rp-kpi:nth-child(even) { border-left:1px solid var(--line); }
            .rp-kpi:nth-child(n+2) { border-top:0; }
            .rp-kpi:nth-child(n+3) { border-top:1px solid var(--line); }
            .rp-kpi:first-child { grid-column:1 / -1; }
            .rp-kpi:first-child + .rp-kpi { border-left:0; border-top:1px solid var(--line); }
            .rp-kpi:nth-child(3) { border-left:1px solid var(--line); }
            .rp-kpi:nth-child(4) { border-left:0; }
            .rp-kpi:nth-child(5) { border-left:1px solid var(--line); }
            .rp-kpi .v { font-size:22px; }
            .rp-long, .rp-print { display:none !important; }
            .rp .card-body { padding:16px; }
        }
        @media print {
            .topnav, .navbar-header, header, footer, .footer, .rp-tools, .page-title-box, .right-bar { display:none !important; }
            .page-content { padding:0 !important; margin:0 !important; }
            .rp .card, .rp-kpis { box-shadow:none; break-inside:avoid; }
            body { background:#fff !important; }
        }
    </style>
@endsection
@section('content')
@php
    $d = $data;
    $fmt = fn($n, $dec = 1) => $n === null ? '–' : number_format((float) $n, $dec, ',', '.');
    $prevWord = $type === 'daily' ? 'kemarin' : 'bulan lalu';
    $units = ['temperature' => '°C', 'humidity' => '%', 'noise' => 'dB'];
    $names = ['temperature' => 'Suhu', 'humidity' => 'Kelembapan', 'noise' => 'Kebisingan'];
    $icons = ['temperature' => 'mdi-thermometer', 'humidity' => 'mdi-water-percent', 'noise' => 'mdi-volume-high'];
    $delta = function ($cur, $prev, $dec = 1, $lowerIsBetter = null) use ($fmt) {
        if ($cur === null || $prev === null) return null;
        $diff = $cur - $prev;
        $dir = abs($diff) < pow(10, -$dec) / 2 ? 'flat' : ($diff > 0 ? 'up' : 'down');
        $cls = $dir === 'flat' || $lowerIsBetter === null ? '' : ($dir . (($dir === 'up') === $lowerIsBetter ? '-bad' : '-good'));
        $icon = ['up' => 'mdi-arrow-up', 'down' => 'mdi-arrow-down', 'flat' => 'mdi-minus'][$dir];
        return ['cls' => $cls, 'icon' => $icon, 'text' => ($diff > 0 ? '+' : ($diff < 0 ? '−' : '')) . $fmt(abs($diff), $dec)];
    };
    $anomDelta = $d['anomalies']['total_prev'] || $d['anomalies']['total'] ? $delta($d['anomalies']['total'], $d['anomalies']['total_prev'], 0, true) : null;
@endphp
<div class="rp">
    <div class="rp-head">
        <div>
            <div class="rp-eyebrow">{{ $title }} · Ringkasan Eksekutif</div>
            <h2>{{ $label }}</h2>
            <p class="src">Data per jam, diperbarui tiap 5 menit · dibuat {{ now()->translatedFormat('j M Y, H:i') }} WIB</p>
        </div>
        <form class="rp-tools" method="get" action="{{ $type === 'daily' ? route('reports.daily') : route('reports.monthly') }}">
            <div class="rp-nav">
                <a href="{{ $prevUrl }}" title="Sebelumnya" aria-label="Periode sebelumnya"><i class="mdi mdi-chevron-left"></i></a>
                @if ($type === 'daily')
                    <input type="date" name="date" value="{{ $value }}" max="{{ today()->toDateString() }}" class="form-control" onchange="this.form.submit()" aria-label="Pilih tanggal">
                @else
                    <input type="month" name="month" value="{{ $value }}" max="{{ today()->format('Y-m') }}" class="form-control" onchange="this.form.submit()" aria-label="Pilih bulan">
                @endif
                @if ($nextUrl)
                    <a href="{{ $nextUrl }}" title="Berikutnya" aria-label="Periode berikutnya"><i class="mdi mdi-chevron-right"></i></a>
                @else
                    <span class="dis"><i class="mdi mdi-chevron-right"></i></span>
                @endif
            </div>
            <a href="{{ $csvUrl }}" class="btn btn-light border"><i class="mdi mdi-download-outline"></i> Unduh CSV</a>
            <button type="button" class="btn btn-primary rp-print" onclick="window.print()"><i class="mdi mdi-printer-outline"></i> Cetak</button>
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="card">
        <div class="card-body rp-brief">
            <h5 class="sec">Ringkasan</h5>
            <ol>
                @foreach ($headline as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
        </div>
    </div>

    {{-- Angka utama --}}
    <div class="rp-kpis">
        <div class="rp-kpi">
            <p><i class="mdi mdi-access-point"></i> Sensor aktif</p>
            <div class="v num">{{ $d['devices']['active'] }}<small>/ {{ $d['devices']['total'] }}</small></div>
            <div class="meta num">{{ number_format($d['readings']['current'], 0, ',', '.') }} data diterima</div>
            @php $x = $delta($d['devices']['active'], $d['devices']['active_prev'], 0, false); @endphp
            @if ($x)<div class="rp-delta {{ $x['cls'] }}"><i class="mdi {{ $x['icon'] }}"></i>{{ $x['text'] }}<span>vs {{ $prevWord }}</span></div>@endif
        </div>
        <div class="rp-kpi">
            <p><i class="mdi mdi-alert-outline"></i> Anomali</p>
            <div class="v num">{{ $d['anomalies']['total'] }}</div>
            <div class="meta num">{{ $d['anomalies']['threshold'] }} di luar batas · {{ $d['anomalies']['offline'] }} offline</div>
            @if ($anomDelta)<div class="rp-delta {{ $anomDelta['cls'] }}"><i class="mdi {{ $anomDelta['icon'] }}"></i>{{ $anomDelta['text'] }}<span>vs {{ $prevWord }}</span></div>@endif
        </div>
        @foreach (['temperature', 'humidity', 'noise'] as $s)
            @php $m = $d['metrics'][$s]; $x = $delta($m['avg'], $m['avg_prev']); @endphp
            <div class="rp-kpi">
                <p><i class="mdi {{ $icons[$s] }}"></i> {{ $names[$s] }}<span class="rp-long"> rata-rata</span></p>
                <div class="v num">{{ $fmt($m['avg']) }}<small>{{ $units[$s] }}</small></div>
                <div class="meta num">{{ $m['min'] === null ? 'Tidak ada data' : 'Rentang '.$fmt($m['min']).' – '.$fmt($m['max']) }}</div>
                @if ($x)<div class="rp-delta"><i class="mdi {{ $x['icon'] }}"></i>{{ $x['text'] }} {{ $units[$s] }}<span>vs {{ $prevWord }}</span></div>@endif
            </div>
        @endforeach
    </div>

    {{-- Tren --}}
    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h5 class="sec">Tren {{ $type === 'daily' ? 'per jam' : 'per hari' }}</h5>
                    <p class="sec-sub">Gabungan semua sensor. Garis = rata-rata, area = rentang terendah–tertinggi.</p>
                </div>
                <div class="rp-legend">
                    <span><i class="ln"></i>Rata-rata</span>
                    <span><i class="ar"></i>Rentang min–maks</span>
                    <span><i class="th"></i>Batas</span>
                </div>
            </div>
            <div class="rp-multi">
                @foreach (['temperature', 'humidity', 'noise'] as $s)
                    <div>
                        <h6>{{ $names[$s] }} <small>{{ $units[$s] }}</small></h6>
                        <div id="trend-{{ $s }}"></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row">
        {{-- Anomali per periode --}}
        <div class="col-xl-7">
            <div class="card rp-eq">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h5 class="sec">Anomali {{ $type === 'daily' ? 'per jam' : 'per hari' }}</h5>
                            <p class="sec-sub">Kapan masalah paling sering terjadi.</p>
                        </div>
                        <div class="rp-legend">
                            <span><i class="sq" style="background:#dc2626"></i>Di luar batas</span>
                            <span><i class="sq" style="background:#9ca3af"></i>Offline</span>
                        </div>
                    </div>
                    @if ($d['anomalies']['total'] === 0)
                        <div class="rp-clear"><i class="mdi mdi-check-circle-outline fs-5"></i> Tidak ada anomali pada periode ini.</div>
                    @else
                        <div id="anomaly-chart"></div>
                    @endif
                </div>
            </div>
        </div>
        {{-- Sensor paling bermasalah --}}
        <div class="col-xl-5">
            <div class="card rp-eq">
                <div class="card-body">
                    <h5 class="sec">Sensor paling bermasalah</h5>
                    <p class="sec-sub">Diurutkan menurut jumlah anomali.</p>
                    @if (empty($d['anomalies']['top_devices']))
                        <div class="rp-clear"><i class="mdi mdi-check-circle-outline fs-5"></i> Semua sensor normal.</div>
                    @else
                        <ul class="rp-list mt-2">
                            @foreach ($d['anomalies']['top_devices'] as $i => $t)
                                <li>
                                    <span class="rank">{{ $i + 1 }}</span>
                                    <div class="main"><b>{{ $t['place'] }}</b><small>{{ $t['serial'] }}</small></div>
                                    <div class="side">
                                        @if ($t['threshold'])<span class="rp-cnt bad" title="Di luar batas">{{ $t['threshold'] }}</span>@endif
                                        @if ($t['offline'])<span class="rp-cnt off" title="Offline">{{ $t['offline'] }}</span>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Per kereta --}}
    <div class="card">
        <div class="card-body pb-2">
            <h5 class="sec">Per kereta</h5>
            <p class="sec-sub mb-3">Rata-rata selama periode dan jumlah anomali.</p>
            <div class="table-responsive">
                <table class="table rp-table">
                    <thead>
                        <tr>
                            <th>Kereta</th>
                            <th>Sensor aktif</th>
                            <th class="n">Suhu</th>
                            <th class="n">Kelembapan</th>
                            <th class="n">Kebisingan</th>
                            <th class="n">Di luar batas</th>
                            <th class="n">Offline</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['trains'] as $t)
                            <tr>
                                <td class="fw-semibold">{{ $t['name'] }}</td>
                                <td>
                                    <div class="rp-act num">
                                        <span>{{ $t['active'] }}/{{ $t['sensors'] }}</span>
                                        <span class="bar"><i style="width:{{ $t['sensors'] ? round($t['active'] / $t['sensors'] * 100) : 0 }}%"></i></span>
                                    </div>
                                </td>
                                <td class="n">{{ $fmt($t['temperature']) }}@if ($t['temperature'] !== null)<span class="muted"> °C</span>@endif</td>
                                <td class="n">{{ $fmt($t['humidity']) }}@if ($t['humidity'] !== null)<span class="muted"> %</span>@endif</td>
                                <td class="n">{{ $fmt($t['noise']) }}@if ($t['noise'] !== null)<span class="muted"> dB</span>@endif</td>
                                <td class="n"><span class="rp-cnt {{ $t['threshold'] ? 'bad' : 'zero' }}">{{ $t['threshold'] }}</span></td>
                                <td class="n"><span class="rp-cnt {{ $t['offline'] ? 'off' : 'zero' }}">{{ $t['offline'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center muted py-4">Belum ada kereta.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Kejadian terakhir --}}
    @if (!empty($d['anomalies']['latest']))
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <h5 class="sec">Kejadian terakhir</h5>
                        <p class="sec-sub">6 anomali terbaru pada periode ini.</p>
                    </div>
                    <a href="{{ route('anomaly.index') }}" class="small fw-semibold">Lihat semua <i class="mdi mdi-arrow-right"></i></a>
                </div>
                <ul class="rp-list mt-2">
                    @foreach ($d['anomalies']['latest'] as $a)
                        @php $at = \Carbon\Carbon::parse($a['at']); @endphp
                        <li>
                            <span class="rp-dot {{ $a['type'] }}"></span>
                            <div class="main"><b>{{ $a['place'] }}</b><small>{{ $a['message'] }}</small></div>
                            <span class="rp-time">{{ $type === 'daily' ? $at->format('H:i') : $at->translatedFormat('j M, H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

</div>
@endsection
@section('scripts')
    <script>
    (function () {
        const D = @json($data);
        const DAILY = @json($type === 'daily');
        const UNITS = { temperature: '°C', humidity: '%', noise: 'dB' };
        const NAMES = { temperature: 'Suhu', humidity: 'Kelembapan', noise: 'Kebisingan' };
        const BLUE = '#257de0';
        const ts = t => new Date(t.replace(' ', 'T')).getTime();
        const nf = (v, d = 1) => v == null ? '–' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
        const MONTHS = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        const label = ms => { const d = new Date(ms); return DAILY ? String(d.getHours()).padStart(2, '0') + ':00' : d.getDate() + ' ' + MONTHS[d.getMonth()]; };
        const css = getComputedStyle(document.documentElement);
        const muted = (css.getPropertyValue('--bs-secondary-color') || '#6b7280').trim();
        const grid = (css.getPropertyValue('--bs-border-color') || '#e5e7eb').trim();
        const base = {
            chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: muted, animations: { enabled: false } },
            grid: { borderColor: grid, strokeDashArray: 3, padding: { left: 4, right: 8 } },
            xaxis: { type: 'datetime', labels: { datetimeUTC: false, rotate: 0, hideOverlappingLabels: true, formatter: (v) => label(v), style: { fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false }, tickAmount: window.innerWidth < 768 ? 4 : 6 },
            dataLabels: { enabled: false },
            legend: { show: false },
        };

        ['temperature', 'humidity', 'noise'].forEach(function (s) {
            const el = document.getElementById('trend-' + s);
            const pts = D.series.filter(p => p[s] && p[s].avg != null);
            if (!pts.length) { el.innerHTML = '<div class="rp-empty">Tidak ada data</div>'; return; }
            const th = D.thresholds[s] || {};
            const lines = [];
            if (th.max != null) lines.push({ y: th.max, borderColor: '#dc2626', strokeDashArray: 4, label: { text: 'Maks ' + nf(th.max, 0), position: 'left', textAnchor: 'start', borderWidth: 0, style: { background: 'transparent', color: '#dc2626', fontSize: '10.5px' } } });
            if (th.min != null) lines.push({ y: th.min, borderColor: '#dc2626', strokeDashArray: 4, label: { text: 'Min ' + nf(th.min, 0), position: 'left', textAnchor: 'start', borderWidth: 0, style: { background: 'transparent', color: '#dc2626', fontSize: '10.5px' } } });
            const all = D.series.map(p => ({ x: ts(p.t), r: p[s] }));
            new ApexCharts(el, Object.assign({}, base, {
                chart: Object.assign({}, base.chart, { type: 'rangeArea', height: 220 }),
                series: [
                    { name: 'Rentang', type: 'rangeArea', data: all.map(p => ({ x: p.x, y: p.r ? [p.r.min, p.r.max] : null })) },
                    { name: 'Rata-rata', type: 'line', data: all.map(p => ({ x: p.x, y: p.r ? p.r.avg : null })) },
                ],
                colors: [BLUE, BLUE],
                fill: { opacity: [0.16, 1] },
                stroke: { curve: 'straight', width: [0, 2] },
                markers: { size: 0, hover: { size: 4 } },
                annotations: { yaxis: lines },
                yaxis: { tickAmount: 4, labels: { formatter: v => nf(v, 0), style: { fontSize: '11px' } } },
                tooltip: {
                    shared: true, x: { formatter: v => label(v) },
                    custom: function ({ dataPointIndex }) {
                        const p = D.series[dataPointIndex];
                        const r = p && p[s];
                        const head = '<div style="padding:6px 10px;font-weight:600;border-bottom:1px solid ' + grid + '">' + label(ts(p.t)) + '</div>';
                        if (!r) return head + '<div style="padding:6px 10px">Tidak ada data</div>';
                        return head + '<div style="padding:6px 10px;line-height:1.6">Rata-rata <b>' + nf(r.avg) + ' ' + UNITS[s] + '</b><br>Rentang ' + nf(r.min) + ' – ' + nf(r.max) + ' ' + UNITS[s] + '</div>';
                    },
                },
            })).render();
        });

        const ae = document.getElementById('anomaly-chart');
        if (ae) {
            new ApexCharts(ae, Object.assign({}, base, {
                chart: Object.assign({}, base.chart, { type: 'bar', height: 260, stacked: true }),
                series: [
                    { name: 'Di luar batas', data: D.anomalies.series.map(p => ({ x: ts(p.t), y: p.threshold })) },
                    { name: 'Offline', data: D.anomalies.series.map(p => ({ x: ts(p.t), y: p.offline })) },
                ],
                colors: ['#dc2626', '#9ca3af'],
                plotOptions: { bar: { columnWidth: '70%', borderRadius: 3, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                stroke: { show: true, width: 1, colors: ['var(--bs-body-bg)'] },
                yaxis: { tickAmount: 4, forceNiceScale: true, labels: { formatter: v => Math.round(v), style: { fontSize: '11px' } } },
                tooltip: { shared: true, intersect: false, x: { formatter: v => label(v) } },
            })).render();
        }
    })();
    </script>
@endsection
