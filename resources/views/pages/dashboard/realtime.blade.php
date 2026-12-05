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
    .rt-attn li { display:grid; grid-template-columns:7.5em minmax(0,17em) minmax(0,1fr); gap:12px; align-items:center; padding:10px 18px; font-size:14px; cursor:pointer; }
    .rt-attn li .rt-chip { justify-self:start; }
    .rt-attn li + li { border-top:1px solid var(--rt-line); }
    .rt-attn li:hover { background:var(--rt-soft); }
    .rt-attn .where { font-weight:600; }
    .rt-attn .where small { display:block; font-weight:400; color:var(--rt-mut); font-size:12px; }
    .rt-ok-note { display:flex; align-items:center; gap:10px; padding:14px 18px; color:var(--rt-ok); font-size:14px; font-weight:500; }

    /* ===== Kereta ===== */
    .rt-trains { display:grid; gap:16px; margin-bottom:20px; }
    .rt-train { border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); padding:16px 18px 18px; min-width:0; }
    .rt-train > header { display:flex; align-items:center; gap:10px; margin-bottom:16px; }
    .rt-train h3 { font-size:17px; font-weight:600; margin:0; }
    .rt-train > header .count { margin-left:auto; color:var(--rt-mut); font-size:13px; }

    .rt-cars { display:grid; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); column-gap:6px; }
    .rt-car { position:relative; height:64px; margin-bottom:12px; background:#eef0f3; border:2px solid var(--c, #cbd0d8); border-radius:8px;
              box-shadow:inset 0 -9px 0 var(--c, #cbd0d8); }
    .rt-car::before { content:""; position:absolute; left:10%; right:10%; top:11px; height:17px; border-radius:4px;
              background:linear-gradient(90deg,transparent 4px,#3b4452 4px calc(100% - 4px),transparent calc(100% - 4px)) 0 0/30px 100% round; opacity:.85; }
    .rt-car::after { content:""; position:absolute; left:14%; right:14%; bottom:-12px; height:10px;
              background:radial-gradient(circle at 5px 5px,#2b313a 4.5px,transparent 5px) left/12px 10px no-repeat,
                         radial-gradient(circle at 5px 5px,#2b313a 4.5px,transparent 5px) 13px 0/12px 10px no-repeat,
                         radial-gradient(circle at 7px 5px,#2b313a 4.5px,transparent 5px) right/12px 10px no-repeat,
                         radial-gradient(circle at 7px 5px,#2b313a 4.5px,transparent 5px) calc(100% - 13px) 0/12px 10px no-repeat; }
    .rt-car.first { border-radius:34px 8px 8px 14px; }
    .rt-car.first::before { left:22%; }
    .rt-car.last { border-radius:8px 34px 14px 8px; }
    .rt-car.last::before { right:22%; }
    .rt-car.first.last { border-radius:34px; }
    .rt-car.is-normal { --c:#22a35a; }
    .rt-car.is-alert { --c:#dc2626; background:#fdf0ef; }
    .rt-car.is-offline { --c:#9ca3af; }
    .rt-car.is-none { border-style:dashed; box-shadow:none; background:transparent; }
    .rt-car.is-none::before { opacity:.18; }
    .rt-car .lbl { position:absolute; left:50%; bottom:13px; transform:translateX(-50%); font-size:11.5px; font-weight:600; white-space:nowrap; color:#1f2937;
              background:rgba(255,255,255,.92); border-radius:4px; padding:0 6px; line-height:17px; }
    .rt-rail { height:2px; background:var(--rt-line); margin:0 2px 14px; }

    .rt-car-panel { min-width:0; }
    .rt-car-panel > .hd { display:none; }
    .rt-sensor { border:1px solid var(--rt-line); border-radius:10px; padding:10px 12px; transition:box-shadow .2s; }
    .rt-sensor + .rt-sensor { margin-top:8px; }
    .rt-sensor.is-alert { border-color:rgba(220,38,38,.45); background:var(--rt-bad-bg); }
    .rt-sensor.is-offline { background:var(--rt-soft); }
    .rt-sensor.is-offline .rt-vals { opacity:.5; }
    .rt-train.flash, .rt-sensor.flash { box-shadow:0 0 0 3px rgba(31,79,224,.35); }
    .rt-sensor .top { display:flex; align-items:center; justify-content:space-between; gap:6px; font-size:12px; color:var(--rt-mut); }
    .rt-sensor .top span:first-child { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .rt-vals { display:flex; flex-wrap:wrap; gap:4px 14px; margin:6px 0 4px; }
    .rt-vals div { min-width:0; }
    .rt-vals div > span { display:block; font-size:11px; color:var(--rt-mut); }
    .rt-vals b { font-size:19px; font-weight:600; letter-spacing:-.01em; line-height:1.2; }
    .rt-vals b small { font-size:12px; font-weight:500; color:var(--rt-mut); margin-left:1px; }
    .rt-vals .out b, .rt-vals .out b small { color:var(--rt-bad); }
    .rt-vals em { display:block; font-style:normal; font-size:11px; color:var(--rt-bad); }
    .rt-sensor footer { font-size:11.5px; color:var(--rt-mut); }
    .rt-sensor footer .warn { color:#b45309; }
    .rt-nosensor { border:1px dashed var(--rt-line); border-radius:10px; padding:10px 12px; font-size:12px; color:var(--rt-mut); text-align:center; }

    .rt-chip { font-size:11.5px; font-weight:600; border-radius:999px; padding:2px 8px; white-space:nowrap; }
    .rt-chip.is-normal { color:var(--rt-ok); background:var(--rt-ok-bg); }
    .rt-chip.is-alert { color:var(--rt-bad); background:var(--rt-bad-bg); }
    .rt-chip.is-offline { color:var(--rt-off); background:var(--rt-off-bg); }

    /* ===== Notifikasi ===== */
    .rt-feed { border:1px solid var(--rt-line); border-radius:12px; background:var(--rt-card); }
    .rt-feed li { display:grid; grid-template-columns:6.5em 16em 5.5em minmax(0,1fr); gap:12px; align-items:baseline; padding:9px 18px; font-size:13.5px; }
    .rt-feed li + li { border-top:1px solid var(--rt-line); }
    .rt-feed time { color:var(--rt-mut); }
    .rt-feed .src { font-weight:600; }
    .rt-feed .msg { color:var(--rt-mut); }
    .rt-feed .rt-chip.Anomali { color:var(--rt-bad); background:var(--rt-bad-bg); }
    .rt-feed .rt-chip.Offline { color:var(--rt-off); background:var(--rt-off-bg); }
    .rt-feed li.rt-empty { display:block; }
    .rt-empty { padding:28px 18px; text-align:center; color:var(--rt-mut); font-size:14px; }

    @media (max-width:767.98px) {
        .rt-sum { grid-template-columns:repeat(2,minmax(0,1fr)); }
        .rt-sum > div:nth-child(3) { border-left:0; }
        .rt-sum > div:nth-child(n+3) { border-top:1px solid var(--rt-line); }
        .rt-sum > div { padding:12px 14px; }
        .rt-sum b { font-size:22px; }
        .rt-attn li { grid-template-columns:auto minmax(0,1fr); }
        .rt-attn li .why { grid-column:2; }
        .rt-train { padding:14px; }
        .rt-car { height:54px; }
        .rt-car .lbl { font-size:10.5px; padding:0 4px; }
        .rt-panels { grid-auto-flow:row; grid-auto-columns:auto; row-gap:12px; }
        .rt-car-panel > .hd { display:block; font-size:12px; font-weight:600; margin-bottom:6px; }
        .rt-feed li { grid-template-columns:auto minmax(0,1fr); gap:2px 10px; }
        .rt-feed .msg { grid-column:1 / -1; }
        .rt-feed .rt-chip { justify-self:start; }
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

    <div class="rt-trains" id="rt-trains"></div>

    <section class="rt-feed">
        <h2>Notifikasi terbaru</h2>
        <ul id="rt-feed"><li class="rt-empty">Memuat…</li></ul>
    </section>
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

        const carName = (n) => n === null || n === undefined || n === '' ? 'Gerbong ?' : 'Gerbong ' + n;

        function sensor(d) {
            const vals = SENSORS.filter(([k]) => d.reading.values[k].value !== null || d.reading.values[k].max !== null || k !== 'voltage')
                .map(([k, label, unit]) => {
                    const v = d.reading.values[k];
                    return `<div class="${v.out ? 'out' : ''}"><span>${label}</span><b class="num">${fmt(v.value)}<small>${unit}</small></b>${v.out ? `<em>${esc(limitText(v))}</em>` : ''}</div>`;
                }).join('');
            let foot = d.last_seen ? `Data terakhir <span data-ago="${esc(d.last_seen)}">${ago(d.last_seen)}</span>` : 'Belum pernah mengirim data';
            // Device mengirim pesan tapi nilainya tidak tersimpan (format/nilai tidak valid).
            if (d.last_seen && d.reading.at && new Date(d.last_seen) - new Date(d.reading.at) > 10 * 60000) {
                foot += ` · <span class="warn">nilai dari <span data-ago="${esc(d.reading.at)}">${ago(d.reading.at)}</span></span>`;
            }
            return `<article class="rt-sensor is-${d.status}" id="dev-${d.id}">
                <div class="top"><span title="${esc(d.name)}">${esc(d.serial)}</span><span class="rt-chip is-${d.status}">${STATUS[d.status]}</span></div>
                <div class="rt-vals">${vals}</div>
                <footer>${foot}</footer></article>`;
        }

        function trainChip(t) {
            if (!t.status) return '';
            const off = t.devices.filter(d => d.status === 'offline').length;
            const bad = t.devices.filter(d => d.status === 'alert').length;
            const text = bad ? `${bad} di luar batas` : off === t.devices.length ? 'Offline' : off ? `${off} offline` : 'Normal';
            return `<span class="rt-chip is-${t.status}">${text}</span>`;
        }

        function trainCard(t) {
            const cars = t.cars.length ? t.cars : [{ number: null, status: null, devices: [] }];
            const on = t.devices.filter(d => d.status !== 'offline').length;
            const body = cars.map((c, i) => `<div class="rt-car is-${c.status || 'none'}${i === 0 ? ' first' : ''}${i === cars.length - 1 ? ' last' : ''}"
                    title="${esc(carName(c.number))}: ${c.status ? STATUS[c.status] : 'belum ada sensor'}"><span class="lbl">${esc(carName(c.number))}</span></div>`).join('');
            const panels = cars.map(c => `<div class="rt-car-panel"><div class="hd">${esc(carName(c.number))}</div>${
                    c.devices.length ? c.devices.map(sensor).join('') : '<div class="rt-nosensor">Belum ada sensor</div>'}</div>`).join('');
            return `<section class="rt-train" id="train-${t.id ?? 'none'}">
                <header><h3>${esc(t.name)}</h3>${trainChip(t)}
                    <span class="count num">${t.devices.length ? `${on}/${t.devices.length} sensor online` : 'Belum ada sensor'}</span></header>
                <div class="rt-cars" aria-hidden="true">${body}</div>
                <div class="rt-rail"></div>
                <div class="rt-cars rt-panels">${panels}</div></section>`;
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

            // Sensor di luar batas tampil satu per satu; sensor offline diringkas per kereta
            // supaya daftar tetap pendek saat banyak sensor mati bersamaan.
            const rows = [];
            data.trains.forEach(t => {
                t.devices.filter(d => d.status === 'alert').forEach(d => rows.push({ order: 0, status: 'alert', target: 'dev-' + d.id,
                    where: `${t.name} · ${place(d)}`, sub: d.serial, why: reasons(d) }));
                const off = t.devices.filter(d => d.status === 'offline');
                if (off.length === 1) {
                    const d = off[0];
                    rows.push({ order: 1, status: 'offline', target: 'dev-' + d.id, where: `${t.name} · ${place(d)}`, sub: d.serial, why: reasons(d) });
                } else if (off.length > 1) {
                    const seen = off.map(d => d.last_seen).filter(Boolean).sort().pop();
                    const cars = [...new Set(off.map(d => d.car).filter(c => c !== null && c !== undefined))];
                    rows.push({ order: 1, status: 'offline', target: 'train-' + (t.id ?? 'none'),
                        where: `${t.name} · ${off.length === t.devices.length ? 'semua' : off.length} sensor`,
                        sub: cars.length ? 'Gerbong ' + cars.join(', ') : off.map(d => d.serial).join(', '),
                        why: seen ? `Offline, data terakhir ${ago(seen)}` : 'Belum pernah mengirim data' });
                }
            });
            rows.sort((a, b) => a.order - b.order);
            $('rt-attn').innerHTML = !s.total ? '<div class="rt-empty">Belum ada sensor terdaftar.</div>'
                : !rows.length ? '<div class="rt-ok-note"><span class="rt-dot"></span>Semua sensor online dan dalam batas normal.</div>'
                : '<ul>' + rows.map(r => `<li data-target="${esc(r.target)}"><span class="rt-chip is-${r.status}">${STATUS[r.status]}</span>
                    <span class="where">${esc(r.where)}<small>${esc(r.sub)}</small></span><span class="why">${esc(r.why)}</span></li>`).join('') + '</ul>';

            $('rt-trains').innerHTML = data.trains.length ? data.trains.map(trainCard).join('')
                : '<div class="rt-empty">Belum ada kereta. Tambahkan lewat menu Administration.</div>';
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

        let alerts = [];
        const when = (a) => {
            if (!a.at) return a.time;
            const d = new Date(a.at);
            return d.toDateString() === new Date().toDateString()
                ? d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
                : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) + ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        };
        function renderAlerts() {
            const rows = alerts.filter(a => !train || String(a.train_id) === train).slice(0, 8);
            $('rt-feed').innerHTML = rows.length ? rows.map(a => `<li><time class="num" title="${esc(a.at ?? '')}">${esc(when(a))}</time>
                <span class="src">${esc(a.train)}${a.car && a.car !== '-' ? ' · ' + esc(carName(a.car)) : ''}</span>
                <span class="rt-chip ${esc(a.status)}">${esc(a.status)}</span><span class="msg">${esc(a.message)}</span></li>`).join('')
                : '<li class="rt-empty">Belum ada notifikasi.</li>';
        }

        async function loadAlerts() {
            try {
                const res = await fetch('/api/alerts/latest', { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                alerts = await res.json();
                renderAlerts();
            } catch (e) { console.error('Gagal memuat notifikasi:', e); }
        }

        window.fetchData = fetchData;
        window.loadAlerts = loadAlerts;

        $('rt-filter').addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;
            train = btn.dataset.train;
            document.querySelectorAll('#rt-filter button').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
            renderAlerts();
            fetchData();
        });

        $('rt-attn').addEventListener('click', (e) => {
            const li = e.target.closest('li[data-target]');
            const el = li && $(li.dataset.target);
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
