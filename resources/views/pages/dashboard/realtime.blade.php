@extends('layouts.master')
@section('title')
    Dashboard Monitoring
@endsection
@section('css')
    <link rel="stylesheet" href="{{ URL::asset('vendor/swiper/swiper-bundle.min.css') }}" />
    <style>
        .dm { --ok:#16a34a; --ok-bg:rgba(22,163,74,.1); --bad:#dc2626; --bad-bg:rgba(220,38,38,.09); --off:#6b7280; --off-bg:rgba(107,114,128,.12);
              --line:var(--bs-border-color); --mut:var(--bs-secondary-color); }
        .dm .num { font-variant-numeric:tabular-nums; }
        .dm .card { border:1px solid var(--line); box-shadow:0 1px 2px rgba(16,24,40,.04); border-radius:12px; }
        .dm .card-title-row { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px 16px; margin-bottom:16px; }
        .dm .card-title-row h4 { font-size:16px; font-weight:600; margin:0; }
        .dm .card-title-row .sub { color:var(--mut); font-size:13px; margin-top:2px; }

        /* Kartu ringkasan */
        .dm-stat .card-body { display:flex; align-items:center; gap:14px; padding:18px 20px; }
        .dm-ico { width:44px; height:44px; border-radius:10px; display:grid; place-items:center; flex:none; font-size:22px; }
        .dm-ico.o { background:rgba(231,99,37,.1); color:#E76325; }
        .dm-ico.g { background:var(--ok-bg); color:var(--ok); }
        .dm-ico.r { background:var(--bad-bg); color:var(--bad); }
        .dm-ico.s { background:var(--off-bg); color:var(--off); }
        .dm-ico.b { background:rgba(37,99,235,.1); color:#2563eb; }
        .dm-ico.y { background:rgba(217,119,6,.12); color:#d97706; }
        .dm-ico.p { background:rgba(106,76,226,.1); color:#6a4ce2; }
        .dm-stat p { margin:0; color:var(--mut); font-size:13px; }
        .dm-stat h3 { margin:2px 0 0; font-size:24px; font-weight:600; letter-spacing:-.01em; }
        .dm-stat h3 small { font-size:14px; font-weight:500; color:var(--mut); }
        .dm-pill { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; border-radius:999px; padding:3px 10px; white-space:nowrap; }
        .dm-pill::before { content:""; width:7px; height:7px; border-radius:50%; background:currentColor; }
        .dm-pill.is-normal, .dm-pill.is-on { color:var(--ok); background:var(--ok-bg); }
        .dm-pill.is-alert { color:var(--bad); background:var(--bad-bg); }
        .dm-pill.is-no_data { color:#a16207; background:rgba(245,158,11,.13); }
        .dm-pill.is-offline, .dm-pill.is-none { color:var(--off); background:var(--off-bg); }

        /* Diagram kereta */
        .dm-tabs { display:flex; flex-wrap:wrap; gap:6px; }
        .dm-tabs button { display:inline-flex; align-items:center; gap:7px; border:1px solid var(--line); background:var(--bs-body-bg); color:inherit;
                          border-radius:8px; padding:6px 12px; font-size:13px; font-weight:500; }
        .dm-tabs button:hover { background:var(--bs-tertiary-bg); }
        .dm-tabs button.active { border-color:#E76325; color:#E76325; background:rgba(231,99,37,.06); }
        .dm-tabs i { width:8px; height:8px; border-radius:50%; background:var(--c, #c4c9d1); }
        .dm .is-normal { --c:var(--ok); } .dm .is-alert { --c:var(--bad); } .dm .is-offline { --c:#9ca3af; }
        .dm .is-no_data { --c:#d97706; }

        .train-slider { position:relative; overflow:hidden; padding:0 44px; }
        .train-slider .swiper-wrapper { align-items:flex-start; transition-property:transform, height; }
        .train-slider .swiper-slide { height:auto; }
        .train-slider .swiper-button-prev, .train-slider .swiper-button-next { color:var(--mut); width:34px; height:34px; border:1px solid var(--line); border-radius:50%; background:var(--bs-body-bg); }
        .train-slider .swiper-button-prev::after, .train-slider .swiper-button-next::after { font-size:14px; font-weight:700; }
        .train-slider .swiper-button-prev { left:0; } .train-slider .swiper-button-next { right:0; }
        .dm-train-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:10px; margin-bottom:6px; }
        .dm-train-head h5 { font-size:18px; font-weight:600; margin:0; }
        .dm-train-head .meta { color:var(--mut); font-size:13px; }
        .dm-pic { position:relative; max-width:620px; margin:0 auto; padding-top:34px; }
        .dm-pic img { display:block; width:100%; height:auto; aspect-ratio:1536/400; object-fit:cover; object-position:center 54%; }
        .dm-marks { position:absolute; left:3%; right:3%; top:0; bottom:0; display:grid; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); pointer-events:none; }
        .dm-mark { display:flex; flex-direction:column; align-items:center; }
        .dm-mark span { display:inline-flex; align-items:center; gap:6px; background:var(--bs-body-bg); border:1px solid var(--line); border-radius:999px;
                        padding:3px 10px 3px 8px; font-size:12px; font-weight:600; white-space:nowrap; box-shadow:0 1px 3px rgba(0,0,0,.06); }
        .dm-mark span::before { content:""; width:8px; height:8px; border-radius:50%; background:var(--c, #c4c9d1); }
        .dm-mark.is-alert span { border-color:rgba(220,38,38,.5); color:var(--bad); }
        .dm-mark b { width:2px; height:26px; background:var(--c, #c4c9d1); opacity:.7; }

        .dm-cars { display:grid; grid-template-columns:minmax(0,1fr); gap:12px; max-width:1100px; margin:16px auto 0; }
        @media (min-width:768px) { .dm-cars { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        .dm-car { border:1px solid var(--line); border-radius:12px; padding:14px 16px; text-align:left; background:var(--bs-card-bg, #fff); container-type:inline-size; }
        .dm-car.is-alert { border-color:rgba(220,38,38,.45); }
        .dm-car .top { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; font-size:14px; font-weight:600; }
        .dm-car .top small { display:block; font-weight:400; color:var(--mut); font-size:12px; margin-top:1px; }
        .dm-car .vals { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin:12px 0; }
        @container (min-width:460px) { .dm-car .vals { grid-template-columns:repeat(4,minmax(0,1fr)); } }
        .dm-car .vals > div { border:1px solid var(--line); border-radius:10px; padding:10px 12px; min-width:0; }
        .dm-car .vals span { display:flex; align-items:center; gap:5px; font-size:12px; color:var(--mut); white-space:nowrap; }
        .dm-car .vals span i { font-size:14px; }
        .dm-car .vals b { display:block; margin-top:4px; font-size:20px; font-weight:600; letter-spacing:-.01em; white-space:nowrap; }
        .dm-car .vals b small { font-size:12px; font-weight:500; color:var(--mut); margin-left:2px; }
        .dm-car .vals .out { border-color:rgba(220,38,38,.45); background:var(--bad-bg); }
        .dm-car .vals .out b, .dm-car .vals .out b small, .dm-car .vals .out span { color:var(--bad); }
        .dm-car.is-offline .vals b { color:var(--mut); }
        .dm-car footer { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--mut); padding-top:10px; border-top:1px solid var(--line); }
        .dm-car.empty { border-style:dashed; color:var(--mut); font-size:12.5px; text-align:center; }
        .dm-legend { display:flex; flex-wrap:wrap; justify-content:center; gap:6px 18px; margin:18px 0 0; color:var(--mut); font-size:12.5px; }
        .dm-legend span { display:inline-flex; align-items:center; gap:6px; }
        .dm-legend span::before { content:""; width:8px; height:8px; border-radius:50%; background:var(--c, #c4c9d1); }

        /* Realtime summary */
        .dm-kpis { display:grid; gap:10px; }
        .dm-kpi { display:flex; align-items:center; gap:12px; border:1px solid var(--line); border-radius:10px; padding:12px 14px; }
        .dm-kpi h4 { margin:0; font-size:20px; font-weight:600; }
        .dm-kpi p { margin:0; color:var(--mut); font-size:12.5px; }

        /* Tabel notifikasi */
        .dm-table { margin:0; font-size:13.5px; --bs-table-bg:transparent; --bs-table-accent-bg:transparent; --bs-table-striped-bg:transparent; }
        .dm-table thead th { font-size:12px; font-weight:600; color:var(--mut); text-transform:uppercase; letter-spacing:.03em; background:var(--bs-tertiary-bg); border-bottom:0; white-space:nowrap; }
        .dm-table td { vertical-align:middle; border-color:var(--line); background:transparent; box-shadow:none; }
        .dm-table tbody tr:hover td { background:var(--bs-tertiary-bg); }
        .dm-table td:first-child { color:var(--mut); white-space:nowrap; }
        .dm-table .src { font-weight:600; white-space:nowrap; }
        .dm-table .dev { color:var(--mut); font-size:12.5px; }
        .dm-table .badge { font-weight:600; border-radius:999px; padding:4px 10px; }
        .dm-table .badge.Anomali { color:var(--bad); background:var(--bad-bg); }
        .dm-table .badge.Offline { color:var(--off); background:var(--off-bg); }
        .dm-empty { padding:28px; text-align:center; color:var(--mut); }

        @media (max-width:767.98px) {
            .dm-stat .card-body { flex-direction:column; align-items:flex-start; gap:8px; padding:14px; }
            .dm-stat h3 { font-size:20px; }
            .train-slider { padding:0; }
            .train-slider .swiper-button-prev, .train-slider .swiper-button-next { display:none; }
            .dm-mark span { font-size:10.5px; padding:2px 6px; }
            .dm-mark b { height:18px; }
            .dm-pic { padding-top:26px; }
        }
    </style>
@endsection

@section('content')
    <x-breadcrub pagetitle="LRTJ" subtitle="Dashboard" title="Monitoring" />

    <div class="container-fluid dm">
        <div class="page-content-wrapper">

            {{-- ===== Ringkasan ===== --}}
            <div class="row g-3 mb-3">
                <div class="col-6 col-xl-3">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico o"><i class="mdi mdi-train"></i></div>
                        <div><p>Kereta Aktif</p><h3 class="num" id="stat-kereta">{{ $keretaAktif }}<small> / {{ $trains->count() }}</small></h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico g"><i class="mdi mdi-access-point"></i></div>
                        <div><p>Device Online</p><h3 class="num" id="stat-online">{{ $deviceOnline }}<small> / {{ $totalDevice }}</small></h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico {{ $deviceOffline ? 'r' : 's' }}" id="stat-offline-ico"><i class="mdi mdi-access-point-off"></i></div>
                        <div><p>Device Offline</p><h3 class="num" id="stat-offline">{{ $deviceOffline }}</h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico {{ $statusSistem === 'Connected' ? 'g' : 'r' }}"><i class="mdi mdi-server-network"></i></div>
                        <div><p>Status Broker</p>
                            <h3><span class="dm-pill {{ $statusSistem === 'Connected' ? 'is-on' : 'is-alert' }}">{{ $statusSistem === 'Connected' ? 'Terhubung' : 'Terputus' }}</span></h3></div>
                    </div></div>
                </div>
            </div>

            {{-- ===== Diagram Kereta ===== --}}
            <div class="card">
                <div class="card-body">
                    <div class="card-title-row">
                        <div><h4>Diagram Kereta &amp; Gerbong</h4><div class="sub">Pilih kereta untuk melihat kondisi tiap gerbong</div></div>
                        <div class="dm-tabs" id="dm-tabs">
                            @foreach ($trains as $i => $train)
                                <button type="button" data-train-id="{{ $train->id }}" class="{{ $i === 0 ? 'active' : '' }}"><i></i>{{ $train->name }}</button>
                            @endforeach
                        </div>
                    </div>

                    @if ($trains->isEmpty())
                        <div class="dm-empty">Belum ada kereta. Tambahkan lewat menu Administration.</div>
                    @endif

                    <div class="swiper-container train-slider">
                        <div class="swiper-wrapper">
                            @foreach ($trains as $train)
                                <div class="swiper-slide" data-train-id="{{ $train->id }}">
                                    <div class="dm-train-head">
                                        <h5>{{ $train->name }}</h5>
                                        <span class="dm-pill is-none" data-role="status">Memuat…</span>
                                        <span class="meta num" data-role="meta"></span>
                                    </div>
                                    <div class="dm-pic">
                                        <img src="{{ URL::asset('kereta.png') }}" alt="Kereta {{ $train->name }}">
                                        <div class="dm-marks" data-role="marks"></div>
                                    </div>
                                    <div class="dm-cars" data-role="cars"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="swiper-button-prev"></div>
                        <div class="swiper-button-next"></div>
                    </div>

                    <div class="dm-legend">
                        <span class="is-normal">Normal</span><span class="is-alert">Di luar batas</span><span class="is-no_data">Tanpa data terbaru</span><span class="is-offline">Offline</span><span>Belum ada sensor</span>
                    </div>
                </div>
            </div>

            {{-- ===== Realtime Summary ===== --}}
            <div class="card">
                <div class="card-body">
                    <div class="card-title-row">
                        <div><h4>Realtime Summary</h4><div class="sub" id="chart-sub">Pembacaan sensor terbaru</div></div>
                    </div>
                    <div class="row g-3 align-items-stretch">
                        <div class="col-xl-9">
                            <div id="realtime-sensor-chart" class="apex-charts" dir="ltr"></div>
                        </div>
                        <div class="col-xl-3">
                            <div class="dm-kpis">
                                <div class="dm-kpi"><div class="dm-ico r"><i class="mdi mdi-thermometer"></i></div>
                                    <div><h4 id="temperature-value" class="num">–</h4><p>Suhu</p></div></div>
                                <div class="dm-kpi"><div class="dm-ico b"><i class="mdi mdi-water-percent"></i></div>
                                    <div><h4 id="humidity-value" class="num">–</h4><p>Kelembapan</p></div></div>
                                <div class="dm-kpi"><div class="dm-ico y"><i class="mdi mdi-volume-high"></i></div>
                                    <div><h4 id="noise-value" class="num">–</h4><p>Kebisingan</p></div></div>
                                <div class="dm-kpi"><div class="dm-ico p"><i class="mdi mdi-flash-outline"></i></div>
                                    <div><h4 id="voltage-value" class="num">–</h4><p>Tegangan</p></div></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ===== Rata-rata ===== --}}
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-4 col-xl">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico r"><i class="mdi mdi-thermometer"></i></div>
                        <div><p>Rata-rata Suhu</p><h3 id="temperature-card-value" class="num">–</h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico b"><i class="mdi mdi-water-percent"></i></div>
                        <div><p>Rata-rata Kelembapan</p><h3 id="humidity-card-value" class="num">–</h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico y"><i class="mdi mdi-volume-high"></i></div>
                        <div><p>Rata-rata Kebisingan</p><h3 id="noise-card-value" class="num">–</h3></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico p"><i class="mdi mdi-flash-outline"></i></div>
                        <div><p>Tegangan</p><h3 id="voltage-card-value" class="num">–</h3></div>
                    </div></div>
                </div>
                <div class="col-12 col-md-4 col-xl">
                    <div class="card dm-stat h-100 mb-0"><div class="card-body">
                        <div class="dm-ico o"><i class="mdi mdi-alert-circle-outline"></i></div>
                        <div><p>Anomali Hari Ini</p><h3 id="anomaly-card-value" class="num">–</h3></div>
                    </div></div>
                </div>
            </div>

            {{-- ===== Notifikasi Terbaru ===== --}}
            <div class="card">
                <div class="card-body">
                    <div class="card-title-row">
                        <div><h4>Notifikasi Terbaru</h4><div class="sub">10 kejadian terakhir dari semua kereta</div></div>
                        <a href="{{ route('anomaly.index') }}" class="btn btn-sm btn-light">Lihat semua</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table dm-table align-middle">
                            <thead>
                                <tr><th>Waktu</th><th>Kereta · Gerbong</th><th>Pesan</th><th>Status</th></tr>
                            </thead>
                            <tbody id="alert-table-body">
                                @forelse ($alertTerbaru as $alert)
                                    @php $isOff = $alert->type === \App\Models\General\Anomaly::TYPE_OFFLINE; @endphp
                                    <tr>
                                        <td class="num">{{ $alert->created_at->isToday() ? $alert->created_at->format('H:i:s') : $alert->created_at->format('d M H:i') }}</td>
                                        <td><div class="src">{{ $alert->device->train->name ?? '-' }}{{ isset($alert->device->cars->car_number) ? ' · Gerbong '.$alert->device->cars->car_number : '' }}</div>
                                            <div class="dev">{{ $alert->device->serial_number ?? '-' }}</div></td>
                                        <td>{{ $alert->displayMessage() }}</td>
                                        <td><span class="badge {{ $isOff ? 'Offline' : 'Anomali' }}">{{ $isOff ? 'Offline' : 'Anomali' }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="dm-empty">Belum ada notifikasi.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ URL::asset('vendor/swiper/swiper-bundle.min.js') }}"></script>
    <script src="{{ URL::asset('vendor/axios/axios.min.js') }}"></script>
    <script src="{{ URL::asset('build/libs/apexcharts/apexcharts.min.js') }}"></script>
    <script src="{{ URL::asset('build/js/pages/dashboard-monitoring.init.js') }}"></script>
    @if (\App\Events\MonitoringUpdated::enabled() && config('broadcasting.default') === 'reverb')
        @php
            $realtimeConfig = [
                'key'    => config('broadcasting.connections.reverb.key'),
                'host'   => config('broadcasting.connections.reverb.options.host'),
                'port'   => (int) config('broadcasting.connections.reverb.options.port'),
                'scheme' => config('broadcasting.connections.reverb.options.scheme'),
                'csrf'   => csrf_token(),
            ];
        @endphp
        {{-- Update realtime lewat Laravel Reverb. Jika gagal tersambung, polling tetap berjalan. --}}
        <script src="{{ URL::asset('build/libs/pusher-js/pusher.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/laravel-echo/echo.iife.js') }}"></script>
        <script>
            (function () {
                const cfg = {!! json_encode($realtimeConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
                const POLL_DEFAULT = 10000, POLL_WHEN_LIVE = 60000;
                try {
                    window.Echo = new Echo({
                        broadcaster: 'reverb', key: cfg.key, wsHost: cfg.host, wsPort: cfg.port, wssPort: cfg.port,
                        forceTLS: cfg.scheme === 'https', enabledTransports: ['ws', 'wss'],
                        auth: { headers: { 'X-CSRF-TOKEN': cfg.csrf } },
                    });
                } catch (e) { console.warn('Realtime tidak aktif, memakai polling:', e); return; }
                const conn = window.Echo.connector.pusher.connection;
                conn.bind('connected', () => { window.iotPollMs = POLL_WHEN_LIVE; });
                ['disconnected', 'unavailable', 'failed'].forEach(ev => conn.bind(ev, () => { window.iotPollMs = POLL_DEFAULT; }));
                // Banyak pesan sensor per detik -> refresh maksimal 1x per 2 detik.
                let pending = null;
                const refresh = (withAlerts) => {
                    if (withAlerts && typeof loadAlerts === 'function') loadAlerts();
                    if (pending) return;
                    pending = setTimeout(() => { pending = null; if (typeof fetchData === 'function') fetchData(); }, 2000);
                };
                window.Echo.private('monitoring').listen('.monitoring.updated', (e) => refresh(e.type === 'alert'));
            })();
        </script>
    @endif
    <script src="{{ URL::asset('build/js/app.js') }}"></script>

    <script>
    {
        const SENSORS = [['temperature', 'Suhu', '°C', 'mdi-thermometer'], ['humidity', 'Kelembapan', '%', 'mdi-water-percent'], ['noise', 'Kebisingan', 'dB', 'mdi-volume-high'], ['voltage', 'Tegangan', 'V', 'mdi-flash-outline']];
        const STATUS = { normal: 'Normal', alert: 'Di luar batas', no_data: 'Tanpa data terbaru', offline: 'Offline' };
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const fmt = (n) => n === null || n === undefined ? '–' : Number(n).toLocaleString('id-ID', { maximumFractionDigits: 1 });
        const ago = (iso) => {
            if (!iso) return null;
            const s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
            if (s < 60) return 'baru saja';
            if (s < 3600) return Math.floor(s / 60) + ' mnt lalu';
            if (s < 86400) return Math.floor(s / 3600) + ' jam lalu';
            return Math.floor(s / 86400) + ' hari lalu';
        };
        const limitText = (v) => v.min !== null && v.max !== null ? `batas ${fmt(v.min)}–${fmt(v.max)}` : v.max !== null ? `maks ${fmt(v.max)}` : `min ${fmt(v.min)}`;

        // ---- Status per gerbong di diagram kereta (dari /api/monitoring/board) ----
        function trainStatus(t) {
            if (!t.devices.length) return ['none', 'Belum ada sensor'];
            const bad = t.devices.filter(d => d.status === 'alert').length;
            const off = t.devices.filter(d => d.status === 'offline').length;
            if (bad) return ['alert', `${bad} di luar batas`];
            if (off === t.devices.length) return ['offline', 'Offline'];
            if (off) return ['offline', `${off} offline`];
            if (t.status === 'no_data') return ['no_data', STATUS.no_data];
            return ['normal', 'Normal'];
        }

        function carCard(c) {
            if (!c.devices.length) return `<div class="dm-car empty">Gerbong ${esc(c.number ?? '?')} · belum ada sensor</div>`;
            return c.devices.map(d => {
                const vals = SENSORS.map(([k, label, unit, icon]) => {
                    const v = d.reading.values[k] || { value: null };
                    const val = v.value === null || v.value === undefined ? '–' : `${fmt(v.value)}<small>${unit}</small>`;
                    return `<div class="${v.out ? 'out' : ''}" title="${v.out ? esc(limitText(v)) : ''}"><span><i class="mdi ${icon}"></i>${label}</span><b class="num">${val}</b></div>`;
                }).join('');
                const seen = d.reading.at && d.status !== 'no_data'
                    ? `Pengukuran terakhir ${ago(d.reading.at)}`
                    : d.last_seen ? `Pesan terakhir ${ago(d.last_seen)}` : 'Belum pernah mengirim data';
                return `<div class="dm-car is-${d.status}">
                    <div class="top"><span>Gerbong ${esc(c.number ?? '?')}<small>${esc(d.serial)}</small></span><span class="dm-pill is-${d.status}">${STATUS[d.status]}</span></div>
                    <div class="vals">${vals}</div><footer><i class="mdi mdi-clock-outline"></i>${seen}</footer></div>`;
            }).join('');
        }

        function renderBoard(board) {
            const byId = Object.fromEntries(board.trains.map(t => [String(t.id), t]));
            document.querySelectorAll('.train-slider .swiper-slide').forEach(slide => {
                const t = byId[slide.dataset.trainId];
                if (!t) return;
                const [st, text] = trainStatus(t);
                const on = t.devices.filter(d => d.status !== 'offline').length;
                const pill = slide.querySelector('[data-role=status]');
                pill.className = 'dm-pill is-' + st;
                pill.textContent = text;
                slide.querySelector('[data-role=meta]').textContent = t.devices.length ? `${on}/${t.devices.length} sensor online` : '';
                const cars = t.cars.length ? t.cars : [{ number: null, status: null, devices: t.devices }];
                slide.querySelector('[data-role=marks]').innerHTML = cars.map(c =>
                    `<div class="dm-mark is-${c.status || 'none'}"><span>Gerbong ${esc(c.number ?? '?')}</span><b></b></div>`).join('');
                slide.querySelector('[data-role=cars]').innerHTML = cars.map(carCard).join('');
                const tab = document.querySelector(`#dm-tabs button[data-train-id="${t.id}"]`);
                if (tab) { tab.classList.remove('is-normal', 'is-alert', 'is-no_data', 'is-offline', 'is-none'); tab.classList.add('is-' + st); }
            });
            if (typeof trainSwiper !== 'undefined' && trainSwiper && trainSwiper.updateAutoHeight) trainSwiper.updateAutoHeight(0);

            // Kartu ringkasan ikut diperbarui tanpa reload halaman.
            const s = board.summary;
            const active = board.trains.filter(t => t.devices.some(d => d.status !== 'offline')).length;
            document.getElementById('stat-kereta').innerHTML = `${active}<small> / ${board.trains.length}</small>`;
            document.getElementById('stat-online').innerHTML = `${s.online}<small> / ${s.total}</small>`;
            document.getElementById('stat-offline').textContent = s.offline;
            document.getElementById('stat-offline-ico').className = 'dm-ico ' + (s.offline ? 'r' : 's');
        }

        async function loadBoard() {
            try {
                const res = await fetch('/api/monitoring/board', { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                renderBoard(await res.json());
            } catch (e) { console.error('Gagal memuat status gerbong:', e); }
        }

        // ---- Hubungkan dengan script dashboard lama (dashboard-monitoring.init.js) ----
        // fetchData & updateRealtimeChart di script lama dipanggil lewat nama global,
        // jadi cukup dibungkus/diganti di sini tanpa perlu build ulang aset.
        const baseFetch = window.fetchData;
        window.fetchData = function () { if (typeof baseFetch === 'function') baseFetch(); loadBoard(); };

        // Tampilkan tanda kosong untuk pembacaan opsional yang tidak dikirim.
        const baseSummary = window.updateSummary;
        window.updateSummary = function (sum) {
            if (typeof baseSummary === 'function') baseSummary(sum);
            for (const [sensor, unit] of [['voltage', 'V'], ['noise', 'dB']]) {
                const value = sum?.[sensor];
                const text = value == null ? '–' : fmt(value) + ' ' + unit;
                for (const id of [sensor + '-value', sensor + '-card-value']) {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                }
            }
        };

        window.updateRealtimeChart = function (rows) {
            if (typeof realtimeChart === 'undefined' || !realtimeChart) return;
            rows = rows || [];
            // Tanpa data, script lama menampilkan "0.0°C"; tampilkan "–" agar tidak dikira nilai asli.
            if (!rows.length) {
                ['temperature-value', 'humidity-value', 'noise-value', 'voltage-value', 'temperature-card-value', 'humidity-card-value', 'noise-card-value', 'voltage-card-value']
                    .forEach(id => { const el = document.getElementById(id); if (el) el.textContent = '–'; });
            }
            realtimeChart.updateOptions({ xaxis: { categories: rows.map(d => String(d.time).slice(-8, -3)) } }, false, false);
            realtimeChart.updateSeries([
                { name: 'Suhu (°C)', data: rows.map(d => d.temperature) },
                { name: 'Kelembapan (%)', data: rows.map(d => d.humidity) },
                { name: 'Kebisingan (dB)', data: rows.map(d => d.noise) },
            ]);
        };

        document.addEventListener('DOMContentLoaded', () => {
            if (typeof realtimeChart !== 'undefined' && realtimeChart) {
                realtimeChart.updateOptions({
                    chart: { height: 290, fontFamily: 'inherit', animations: { enabled: false }, zoom: { enabled: false } },
                    colors: ['#dc2626', '#2563eb', '#d97706'],
                    stroke: { curve: 'smooth', width: 2.2 },
                    grid: { borderColor: 'rgba(148,163,184,.25)', strokeDashArray: 4 },
                    xaxis: { title: { text: undefined }, tickAmount: 8, labels: { rotate: 0, style: { colors: '#6b7280' } }, axisBorder: { show: false }, axisTicks: { show: false } },
                    yaxis: { labels: { style: { colors: '#6b7280' }, formatter: (v) => v === null || v === undefined ? '' : Math.round(v) } },
                    legend: { position: 'top', horizontalAlign: 'left', fontSize: '13px' },
                    tooltip: { shared: true, y: { formatter: (v) => v === null || v === undefined ? '–' : fmt(v) } },
                    noData: { text: 'Belum ada data sensor untuk kereta ini', style: { color: '#6b7280', fontSize: '13px' } },
                });
            }
            if (typeof trainSwiper !== 'undefined' && trainSwiper) {
                // Tinggi slider mengikuti kereta yang aktif (bukan kereta dengan gerbong terbanyak).
                trainSwiper.params.autoHeight = true;
                trainSwiper.update();
                const tabs = document.querySelectorAll('#dm-tabs button');
                const sync = () => {
                    tabs.forEach((b, i) => b.classList.toggle('active', i === trainSwiper.activeIndex));
                    const name = tabs[trainSwiper.activeIndex]?.textContent.trim();
                    document.getElementById('chart-sub').textContent = name ? `Pembacaan sensor terbaru · ${name}` : 'Pembacaan sensor terbaru';
                };
                tabs.forEach((b, i) => b.addEventListener('click', () => trainSwiper.slideTo(i)));
                trainSwiper.on('slideChange', sync);
                sync();
            }
            loadBoard();
        });

        // ---- Tabel notifikasi ----
        async function loadAlerts() {
            try {
                const res = await fetch('/api/alerts/latest', { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const rows = await res.json();
                const when = (a) => {
                    if (!a.at) return a.time;
                    const d = new Date(a.at);
                    return d.toDateString() === new Date().toDateString()
                        ? d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
                        : d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                };
                document.getElementById('alert-table-body').innerHTML = rows.length ? rows.map(a => `<tr>
                        <td class="num">${esc(when(a))}</td>
                        <td><div class="src">${esc(a.train)}${a.car && a.car !== '-' ? ' · Gerbong ' + esc(a.car) : ''}</div><div class="dev">${esc(a.device)}</div></td>
                        <td>${esc(a.message)}</td>
                        <td><span class="badge ${esc(a.status)}">${esc(a.status)}</span></td></tr>`).join('')
                    : '<tr><td colspan="4" class="dm-empty">Belum ada notifikasi.</td></tr>';
            } catch (e) { console.error('Gagal memuat notifikasi:', e); }
        }
        window.loadAlerts = loadAlerts;

        // Polling cadangan; lebih jarang saat realtime tersambung (window.iotPollMs).
        (function scheduleAlerts() { setTimeout(() => { loadAlerts(); scheduleAlerts(); }, window.iotPollMs || 10000); })();
    }
    </script>
@endsection
