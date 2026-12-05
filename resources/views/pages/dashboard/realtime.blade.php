@extends('layouts.master')
@section('title')
    Monitoring Realtime
@endsection

@section('css')
<style>
    .rt { --rt-ok:#15803d; --rt-ok-bg:rgba(22,163,74,.10); --rt-bad:#c2261d; --rt-bad-bg:rgba(220,38,38,.09); --rt-off:#6b7280; --rt-off-bg:rgba(107,114,128,.12);
          --rt-line:var(--bs-border-color); --rt-mut:var(--bs-secondary-color); --rt-card:var(--bs-body-bg); --rt-soft:var(--bs-tertiary-bg); padding-top:8px; }
    .rt .num { font-variant-numeric: tabular-nums; }
    .rt-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px 24px; margin-bottom:18px; }
    .rt-head h1 { font-size:24px; font-weight:600; letter-spacing:-.01em; margin:0; }
    .rt-head p { margin:4px 0 0; color:var(--rt-mut); font-size:14px; }
    .rt-live { display:inline-flex; align-items:center; gap:8px; }
    .rt-dot { width:8px; height:8px; border-radius:50%; background:var(--rt-ok); flex:none; }
    .rt-dot.stale { background:var(--rt-off); }
    @media (prefers-reduced-motion: no-preference) { .rt-dot:not(.stale) { animation: rt-pulse 2s ease-out infinite; } }
    @keyframes rt-pulse { 0% { box-shadow:0 0 0 0 rgba(22,163,74,.45); } 70% { box-shadow:0 0 0 7px rgba(22,163,74,0); } 100% { box-shadow:0 0 0 0 rgba(22,163,74,0); } }

    .rt-filter { display:flex; flex-wrap:wrap; gap:6px; }
    .rt-filter button { border:1px solid var(--rt-line); background:var(--rt-card); color:inherit; border-radius:8px; padding:7px 14px; font-size:14px; min-height:38px; }
    .rt-filter button:hover { background:var(--rt-soft); }
    .rt-filter button[aria-pressed="true"] { background:var(--bs-emphasis-color); border-color:var(--bs-emphasis-color); color:var(--bs-body-bg); }

    .rt-sum { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); margin-bottom:16px; overflow:hidden; }
    .rt-sum > div { padding:16px 20px; }
    .rt-sum > div + div { border-left:1px solid var(--rt-line); }
    .rt-sum b { display:block; font-size:30px; line-height:1.1; font-weight:600; letter-spacing:-.02em; }
    .rt-sum b small { font-size:16px; font-weight:500; color:var(--rt-mut); }
    .rt-sum > div > span { color:var(--rt-mut); font-size:13px; }
    .rt-sum .bad b { color:var(--rt-bad); }
    .rt-sum .good b { color:var(--rt-ok); }

    .rt-attn { border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); margin-bottom:20px; }
    .rt-attn h2, .rt-feed h2 { font-size:15px; font-weight:600; margin:0; padding:14px 18px; border-bottom:1px solid var(--rt-line); }
    .rt-attn ul, .rt-feed ul { list-style:none; margin:0; padding:0; }
    .rt-attn li { display:grid; grid-template-columns:auto minmax(0,14em) minmax(0,1fr); gap:12px; align-items:center; padding:10px 18px; font-size:14px; cursor:pointer; }
    .rt-attn li + li { border-top:1px solid var(--rt-line); }
    .rt-attn li:hover { background:var(--rt-soft); }
    .rt-attn .where { font-weight:600; }
    .rt-attn .where small { display:block; font-weight:400; color:var(--rt-mut); font-size:12px; }
    .rt-ok-note { display:flex; align-items:center; gap:10px; padding:14px 18px; color:var(--rt-ok); font-size:14px; font-weight:500; }

    .rt-layout { display:grid; grid-template-columns:minmax(0,1fr) 340px; gap:20px; align-items:start; }
    .rt-train { margin-bottom:22px; }
    .rt-train header { display:flex; align-items:baseline; gap:10px; margin-bottom:10px; }
    .rt-train h3 { font-size:17px; font-weight:600; margin:0; }
    .rt-train header span { color:var(--rt-mut); font-size:13px; }
    .rt-tiles { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:12px; }

    .rt-tile { border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); padding:14px 16px 12px; transition:box-shadow .2s; }
    .rt-tile.is-alert { border-color:rgba(220,38,38,.45); }
    .rt-tile.is-offline { background:var(--rt-soft); }
    .rt-tile.is-offline .rt-vals { opacity:.55; }
    .rt-tile.flash { box-shadow:0 0 0 3px rgba(31,79,224,.35); }
    .rt-tile .top { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; }
    .rt-tile .ttl { font-weight:600; font-size:15px; line-height:1.25; }
    .rt-tile .ttl small { display:block; font-weight:400; font-size:12px; color:var(--rt-mut); margin-top:2px; overflow-wrap:anywhere; }
    .rt-chip { font-size:12px; font-weight:600; border-radius:999px; padding:3px 9px; white-space:nowrap; }
    .rt-chip.is-normal { color:var(--rt-ok); background:var(--rt-ok-bg); }
    .rt-chip.is-alert { color:var(--rt-bad); background:var(--rt-bad-bg); }
    .rt-chip.is-offline { color:var(--rt-off); background:var(--rt-off-bg); }
    .rt-vals { display:grid; grid-template-columns:1fr 1fr; gap:10px 12px; margin:14px 0 10px; }
    .rt-vals div > span { display:block; font-size:12px; color:var(--rt-mut); }
    .rt-vals b { font-size:22px; font-weight:600; letter-spacing:-.01em; }
    .rt-vals b small { font-size:13px; font-weight:500; color:var(--rt-mut); margin-left:2px; }
    .rt-vals .out b, .rt-vals .out b small { color:var(--rt-bad); }
    .rt-vals em { display:block; font-style:normal; font-size:11.5px; color:var(--rt-bad); }
    .rt-tile footer { font-size:12px; color:var(--rt-mut); border-top:1px solid var(--rt-line); padding-top:8px; }

    .rt-feed { border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); position:sticky; top:84px; }
    .rt-feed li { display:grid; grid-template-columns:4.8em minmax(0,1fr); gap:10px; padding:10px 18px; font-size:13.5px; }
    .rt-feed li + li { border-top:1px solid var(--rt-line); }
    .rt-feed time { color:var(--rt-mut); }
    .rt-feed .src { font-weight:600; }
    .rt-feed .src i { font-style:normal; font-weight:600; font-size:11px; border-radius:4px; padding:1px 6px; margin-left:6px; vertical-align:1px; }
    .rt-feed .src i.Anomali { color:var(--rt-bad); background:var(--rt-bad-bg); }
    .rt-feed .src i.Offline { color:var(--rt-off); background:var(--rt-off-bg); }
    .rt-feed p { margin:2px 0 0; color:var(--rt-mut); }
    .rt-empty { padding:28px 18px; text-align:center; color:var(--rt-mut); font-size:14px; }

    @media (max-width:1199.98px) { .rt-layout { grid-template-columns:minmax(0,1fr); } .rt-feed { position:static; } }
    @media (max-width:767.98px) {
        .rt-sum { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .rt-sum > div:nth-child(3) { border-left:0; }
        .rt-sum > div:nth-child(n+3) { border-top:1px solid var(--rt-line); }
        .rt-attn li { grid-template-columns:auto minmax(0,1fr); }
        .rt-attn li .why { grid-column:2; }
        .rt-sum > div { padding:12px 14px; }
        .rt-sum b { font-size:22px; }
        .rt-tiles { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
        .rt-tile { padding:12px; }
        .rt-tile .top { flex-direction:column-reverse; align-items:flex-start; gap:6px; }
        .rt-tile .ttl small { word-break:break-all; }
        .rt-vals { grid-template-columns:minmax(0,1fr); gap:6px; margin:10px 0 8px; }
        .rt-vals b { font-size:18px; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid rt">
    <div class="rt-head">
        <div>
            <h1>Monitoring realtime</h1>
            <p class="rt-live"><span class="rt-dot" id="rt-dot"></span><span id="rt-updated">Memuat data…</span></p>
        </div>
        <div class="rt-filter" id="rt-filter" role="group" aria-label="Pilih kereta">
            <button type="button" data-train="" aria-pressed="true">Semua kereta</button>
            @foreach ($trains as $train)
                <button type="button" data-train="{{ $train->id }}" aria-pressed="false">{{ $train->name }}</button>
            @endforeach
        </div>
    </div>

    <div class="rt-sum">
        <div id="sum-attn"><b class="num">–</b><span>Perlu dicek</span></div>
        <div><b class="num" id="sum-online">–</b><span>Sensor online</span></div>
        <div><b class="num" id="sum-anom">–</b><span>Anomali hari ini</span></div>
        <div><b class="num" id="sum-last">–</b><span>Data terakhir masuk</span></div>
    </div>

    <section class="rt-attn" aria-live="polite">
        <h2>Perlu dicek sekarang</h2>
        <div id="rt-attn"></div>
    </section>

    <div class="rt-layout">
        <div id="rt-trains"></div>
        <aside class="rt-feed">
            <h2>Notifikasi terbaru</h2>
            <ul id="rt-feed"><li class="rt-empty" style="display:block">Memuat…</li></ul>
        </aside>
    </div>
</div>
@endsection

@section('scripts')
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
        const INITIAL = {!! json_encode($board, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
        const SENSORS = [
            ['temperature', 'Suhu', '°C'], ['humidity', 'Kelembapan', '%'],
            ['noise', 'Kebisingan', 'dB'], ['voltage', 'Tegangan', 'V'],
        ];
        const STATUS = { normal: 'Normal', alert: 'Di luar batas', offline: 'Offline' };
        const $ = (id) => document.getElementById(id);
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const fmt = (n) => n === null || n === undefined ? '–' : Number(n).toLocaleString('id-ID', { maximumFractionDigits: 1 });
        const ago = (iso) => {
            if (!iso) return null;
            const s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
            if (s < 10) return 'baru saja';
            if (s < 60) return s + ' dtk lalu';
            if (s < 3600) return Math.floor(s / 60) + ' mnt lalu';
            if (s < 86400) return Math.floor(s / 3600) + ' jam lalu';
            return Math.floor(s / 86400) + ' hari lalu';
        };
        const place = (d) => d.car ? 'Gerbong ' + d.car : d.name;
        const limitText = (v) => v.min !== null && v.max !== null ? `batas ${fmt(v.min)}–${fmt(v.max)}` : v.max !== null ? `maks ${fmt(v.max)}` : `min ${fmt(v.min)}`;

        let train = '';
        let data = INITIAL;
        let fetchedAt = Date.now();

        function reasons(d) {
            if (d.status === 'offline') {
                const t = ago(d.last_seen);
                return t ? `Offline, data terakhir ${t}` : 'Belum pernah mengirim data';
            }
            return SENSORS.filter(([k]) => d.reading.values[k]?.out)
                .map(([k, label, unit]) => { const v = d.reading.values[k]; return `${label} ${fmt(v.value)} ${unit} (${limitText(v)})`; })
                .join(' · ');
        }

        function tile(d) {
            const vals = SENSORS.filter(([k]) => k !== 'voltage' || d.reading.values[k].value !== null || d.reading.values[k].max !== null)
                .map(([k, label, unit]) => {
                    const v = d.reading.values[k];
                    return `<div class="${v.out ? 'out' : ''}"><span>${label}</span><b class="num">${fmt(v.value)}<small>${unit}</small></b>${v.out ? `<em>${esc(limitText(v))}</em>` : ''}</div>`;
                }).join('');
            const seen = d.status === 'offline'
                ? (d.last_seen ? `Data terakhir <span data-ago="${esc(d.last_seen)}">${ago(d.last_seen)}</span>` : 'Belum pernah mengirim data')
                : `Diperbarui <span data-ago="${esc(d.reading.at)}">${ago(d.reading.at) ?? '–'}</span>`;
            return `<article class="rt-tile is-${d.status}" id="dev-${d.id}">
                <div class="top"><div class="ttl">${esc(place(d))}<small>${esc(d.serial)}</small></div><span class="rt-chip is-${d.status}">${STATUS[d.status]}</span></div>
                <div class="rt-vals">${vals}</div>
                <footer>${seen}</footer></article>`;
        }

        function render() {
            const s = data.summary;
            const attn = s.offline + s.alert;
            const sa = $('sum-attn');
            sa.className = attn ? 'bad' : (s.total ? 'good' : '');
            sa.querySelector('b').textContent = s.total ? attn : '–';
            $('sum-online').innerHTML = s.total ? `${s.online}<small> / ${s.total}</small>` : '–';
            $('sum-anom').textContent = s.anomalies_today;
            $('sum-last').innerHTML = s.last_data_at ? `<span data-ago="${esc(s.last_data_at)}">${ago(s.last_data_at)}</span>` : '–';

            const list = data.trains.flatMap(t => t.devices.map(d => ({ ...d, trainName: t.name })))
                .filter(d => d.status !== 'normal')
                .sort((a, b) => (a.status === 'alert' ? 0 : 1) - (b.status === 'alert' ? 0 : 1));
            $('rt-attn').innerHTML = !s.total ? '<div class="rt-empty">Belum ada sensor terdaftar.</div>'
                : !list.length ? '<div class="rt-ok-note"><span class="rt-dot"></span>Semua sensor online dan dalam batas normal.</div>'
                : '<ul>' + list.map(d => `<li data-dev="${d.id}"><span class="rt-chip is-${d.status}">${STATUS[d.status]}</span>
                    <span class="where">${esc(d.trainName)} · ${esc(place(d))}<small>${esc(d.serial)}</small></span><span class="why">${esc(reasons(d))}</span></li>`).join('') + '</ul>';

            $('rt-trains').innerHTML = data.trains.length ? data.trains.map(t => {
                const on = t.devices.filter(d => d.status !== 'offline').length;
                return `<section class="rt-train"><header><h3>${esc(t.name)}</h3><span class="num">${on} dari ${t.devices.length} sensor online</span></header>
                    <div class="rt-tiles">${t.devices.map(tile).join('')}</div></section>`;
            }).join('') : '<div class="rt-empty">Belum ada sensor untuk kereta ini. Tambahkan lewat menu Device.</div>';
            tick();
        }

        function tick() {
            document.querySelectorAll('[data-ago]').forEach(el => { el.textContent = ago(el.dataset.ago) ?? '–'; });
            const age = Math.round((Date.now() - fetchedAt) / 1000);
            const stale = age > 60;
            $('rt-dot').classList.toggle('stale', stale);
            $('rt-updated').textContent = stale
                ? `Koneksi terputus, data terakhir dimuat ${ago(new Date(fetchedAt).toISOString())}`
                : `Live · diperbarui otomatis, terakhir ${new Date(fetchedAt).toLocaleTimeString('id-ID')}`;
        }

        async function fetchData() {
            try {
                const res = await fetch('/api/monitoring/board' + (train ? '?train_id=' + encodeURIComponent(train) : ''), { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                data = await res.json();
                fetchedAt = Date.now();
                render();
            } catch (e) { console.error('Gagal memuat data realtime:', e); tick(); }
        }

        async function loadAlerts() {
            try {
                const res = await fetch('/api/alerts/latest', { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const rows = await res.json();
                $('rt-feed').innerHTML = rows.length ? rows.map(a => `<li><time class="num">${esc(a.time)}</time><div>
                    <div class="src">${esc(a.train)}${a.car && a.car !== '-' ? ' · Gerbong ' + esc(a.car) : ''}<i class="${esc(a.status)}">${esc(a.status)}</i></div>
                    <p>${esc(a.message)}</p></div></li>`).join('') : '<li class="rt-empty" style="display:block">Belum ada notifikasi.</li>';
            } catch (e) { console.error('Gagal memuat notifikasi:', e); }
        }

        window.fetchData = fetchData;
        window.loadAlerts = loadAlerts;

        $('rt-filter').addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;
            train = btn.dataset.train;
            document.querySelectorAll('#rt-filter button').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
            fetchData();
        });

        $('rt-attn').addEventListener('click', (e) => {
            const li = e.target.closest('li[data-dev]');
            const el = li && $('dev-' + li.dataset.dev);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.add('flash');
            setTimeout(() => el.classList.remove('flash'), 1600);
        });

        (function poll() { setTimeout(() => { fetchData(); loadAlerts(); poll(); }, window.iotPollMs || 10000); })();
        setInterval(tick, 1000);
        render();
        loadAlerts();
    }
    </script>
@endsection
