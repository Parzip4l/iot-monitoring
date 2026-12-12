@extends('layouts.master')
@section('title', 'Analytics IoT')
@section('css')
    <link href="{{ URL::asset('build/libs/apexcharts/apexcharts.css') }}" rel="stylesheet" type="text/css" />
    <style>
        .an { --ok:#16a34a; --bad:#dc2626; --bad-bg:rgba(220,38,38,.09); --off:#6b7280; --off-bg:rgba(107,114,128,.12);
              --line:var(--bs-border-color); --mut:var(--bs-secondary-color); }
        .an .num { font-variant-numeric:tabular-nums; }
        .an .card { border:1px solid var(--line); box-shadow:0 1px 2px rgba(16,24,40,.04); border-radius:12px; }
        .an-head { display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:10px 16px; margin-bottom:14px; }
        .an-head h4 { font-size:16px; font-weight:600; margin:0; }
        .an-head .sub { color:var(--mut); font-size:13px; margin-top:2px; }

        /* Filter */
        .an-filter .card-body { display:flex; flex-wrap:wrap; align-items:flex-end; gap:14px 20px; padding:16px 20px; }
        .an-filter label { display:block; font-size:12px; font-weight:600; color:var(--mut); margin-bottom:6px; }
        .an-filter .form-select, .an-filter .form-control { min-width:180px; }
        .an-dates { display:flex; align-items:center; gap:8px; }
        .an-dates span { color:var(--mut); }
        .an-seg { display:inline-flex; border:1px solid var(--line); border-radius:8px; padding:2px; background:var(--bs-tertiary-bg); }
        .an-seg button { border:0; background:transparent; color:inherit; border-radius:6px; padding:6px 12px; font-size:13px; font-weight:500; white-space:nowrap; }
        .an-seg button[aria-pressed="true"] { background:var(--bs-body-bg); box-shadow:0 1px 2px rgba(16,24,40,.12); font-weight:600; }
        .an-period { margin-left:auto; color:var(--mut); font-size:12.5px; text-align:right; }

        /* KPI */
        .an-kpi .card-body { display:flex; gap:14px; align-items:flex-start; padding:18px 20px; }
        .an-ico { width:42px; height:42px; border-radius:10px; display:grid; place-items:center; flex:none; font-size:21px; }
        .an-ico.r { background:rgba(220,38,38,.09); color:#dc2626; }
        .an-ico.b { background:rgba(37,99,235,.1); color:#2563eb; }
        .an-ico.y { background:rgba(217,119,6,.12); color:#d97706; }
        .an-ico.o { background:rgba(231,99,37,.1); color:#E76325; }
        .an-ico.p { background:rgba(106,76,226,.1); color:#6a4ce2; }
        .an-kpi p { margin:0; color:var(--mut); font-size:13px; }
        .an-kpi h3 { margin:2px 0 2px; font-size:24px; font-weight:600; letter-spacing:-.01em; }
        .an-kpi h3 small { font-size:14px; font-weight:500; color:var(--mut); margin-left:2px; }
        .an-kpi .rng { font-size:12.5px; color:var(--mut); }

        /* Grafik */
        .an-chart-empty { display:none; height:340px; align-items:center; justify-content:center; text-align:center; color:var(--mut); font-size:14px; }

        /* Anomali */
        .an-anom ul { list-style:none; margin:0; padding:0; }
        .an-anom li { padding:10px 0; }
        .an-anom li + li { border-top:1px solid var(--line); }
        .an-anom .row1 { display:flex; justify-content:space-between; align-items:baseline; font-size:14px; }
        .an-anom .row1 b { font-size:16px; font-weight:600; }
        .an-anom .bar { height:6px; border-radius:3px; background:var(--bs-tertiary-bg); margin-top:6px; overflow:hidden; }
        .an-anom .bar i { display:block; height:100%; border-radius:3px; background:var(--c); }
        .an-anom .total { display:flex; justify-content:space-between; align-items:baseline; padding-bottom:12px; margin-bottom:4px; border-bottom:1px solid var(--line); }
        .an-anom .total b { font-size:28px; font-weight:600; letter-spacing:-.02em; }
        .an-anom .total span { color:var(--mut); font-size:13px; }
        .an-anom .note { color:var(--mut); font-size:12.5px; margin:12px 0 0; }
        .an-ok { display:flex; gap:10px; align-items:center; padding:12px 14px; border-radius:10px; background:rgba(22,163,74,.08); color:var(--ok); font-size:14px; font-weight:500; margin-top:6px; }

        /* Tabel */
        .an-table { font-size:13.5px; --bs-table-bg:transparent; --bs-table-accent-bg:transparent; --bs-table-striped-bg:transparent; }
        .an-table thead th { font-size:12px; font-weight:600; color:var(--mut); text-transform:uppercase; letter-spacing:.03em; background:var(--bs-tertiary-bg); border:0 !important; white-space:nowrap; }
        .an-table td { border-left:0 !important; border-right:0 !important; border-color:var(--line); vertical-align:middle; background:transparent; }
        .an .an-table.table > tbody > tr > td { background-color:transparent; }
        .an .an-table.table > tbody > tr:hover > td { background-color:var(--bs-tertiary-bg); }
        .an-table td.n { text-align:right; font-variant-numeric:tabular-nums; }
        .an-table th.n { text-align:right; }
        .an-table .src { font-weight:600; }
        .an-table .dev { color:var(--mut); font-size:12px; }
        .an-sum td.n b { font-weight:600; }
        .an-sum td.n small { display:block; color:var(--mut); font-size:11.5px; }
        .an-sum .cnt { display:inline-block; min-width:28px; text-align:center; border-radius:999px; padding:2px 8px; font-weight:600; font-size:12.5px; }
        .an-sum .cnt.bad { color:#dc2626; background:rgba(220,38,38,.09); }
        .an-sum .cnt.off { color:#4b5563; background:rgba(107,114,128,.14); }
        .an-sum .cnt.zero { color:var(--mut); }
        .an-sum .seen { white-space:nowrap; color:var(--mut); font-size:12.5px; }
        .an-sum .seen.stale { color:#b45309; }
        .an-empty { padding:24px; text-align:center; color:var(--mut); }

        @media (max-width:767.98px) {
            .an-period { margin-left:0; text-align:left; }
            .an-filter .form-select, .an-filter .form-control { min-width:0; }
            .an-dates { flex-wrap:wrap; }
            .an-kpi .card-body { flex-direction:column; gap:8px; padding:14px; }
            .an-kpi h3 { font-size:20px; }
        }
    </style>
@endsection

@section('content')
<x-breadcrub pagetitle="LRTJ" subtitle="Analytics" title="IoT Analytics" />

<div class="container-fluid an">
    <div class="page-content-wrapper">

        {{-- ===== Filter ===== --}}
        <div class="card an-filter mb-3">
            <div class="card-body">
                <div>
                    <label for="filter-train">Kereta</label>
                    <select class="form-select" id="filter-train">
                        <option value="">Semua kereta</option>
                        @foreach($trains as $train)
                            <option value="{{ $train->id }}">{{ $train->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Periode</label>
                    <div class="an-seg" id="preset" role="group" aria-label="Periode cepat">
                        <button type="button" data-days="1">Hari ini</button>
                        <button type="button" data-days="7" aria-pressed="true">7 hari</button>
                        <button type="button" data-days="30">30 hari</button>
                    </div>
                </div>
                <div>
                    <label for="start-date">Rentang tanggal</label>
                    <div class="an-dates">
                        <input type="date" id="start-date" class="form-control" aria-label="Dari tanggal">
                        <span>–</span>
                        <input type="date" id="end-date" class="form-control" aria-label="Sampai tanggal">
                    </div>
                </div>
                <div class="an-period" id="analytics-note">Memuat data…</div>
            </div>
        </div>

        {{-- ===== KPI ===== --}}
        <div class="row g-3 mb-3" id="kpi-cards">
            <div class="col-6 col-md-4 col-xl">
                <div class="card an-kpi h-100 mb-0"><div class="card-body">
                    <div class="an-ico r"><i class="mdi mdi-thermometer"></i></div>
                    <div><p>Rata-rata suhu</p><h3 class="num" id="avg-temperature">–</h3><div class="rng num" id="rng-temperature"></div></div>
                </div></div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="card an-kpi h-100 mb-0"><div class="card-body">
                    <div class="an-ico b"><i class="mdi mdi-water-percent"></i></div>
                    <div><p>Rata-rata kelembapan</p><h3 class="num" id="avg-humidity">–</h3><div class="rng num" id="rng-humidity"></div></div>
                </div></div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="card an-kpi h-100 mb-0"><div class="card-body">
                    <div class="an-ico y"><i class="mdi mdi-volume-high"></i></div>
                    <div><p>Rata-rata kebisingan</p><h3 class="num" id="avg-noise">–</h3><div class="rng num" id="rng-noise"></div></div>
                </div></div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="card an-kpi h-100 mb-0"><div class="card-body">
                    <div class="an-ico p"><i class="mdi mdi-flash-outline"></i></div>
                    <div><p>Rata-rata tegangan</p><h3 class="num" id="avg-voltage">–</h3><div class="rng num" id="rng-voltage"></div></div>
                </div></div>
            </div>
            <div class="col-12 col-md-4 col-xl">
                <div class="card an-kpi h-100 mb-0"><div class="card-body">
                    <div class="an-ico o"><i class="mdi mdi-alert-circle-outline"></i></div>
                    <div><p>Anomali</p><h3 class="num" id="anomali-count">–</h3><div class="rng" id="anomali-split"></div></div>
                </div></div>
            </div>
        </div>

        {{-- ===== Grafik ===== --}}
        <div class="row g-3 mb-3">
            <div class="col-xl-8">
                <div class="card h-100 mb-0">
                    <div class="card-body">
                        <div class="an-head">
                            <div><h4>Tren sensor</h4><div class="sub" id="chart-sub">–</div></div>
                            <div class="an-seg" id="metric" role="tablist" aria-label="Pilih sensor">
                                <button type="button" data-metric="temperature" aria-pressed="true">Suhu</button>
                                <button type="button" data-metric="humidity">Kelembapan</button>
                                <button type="button" data-metric="noise">Kebisingan</button>
                                <button type="button" data-metric="voltage">Tegangan</button>
                            </div>
                        </div>
                        <div id="iot-chart" class="apex-charts" dir="ltr"></div>
                        <div class="an-chart-empty" id="chart-empty">Tidak ada data sensor pada periode ini.</div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card h-100 mb-0 an-anom">
                    <div class="card-body">
                        <div class="an-head"><div><h4>Anomali per sensor</h4><div class="sub">Jumlah kejadian pada periode terpilih</div></div></div>
                        <div id="anomali-pie"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== Ringkasan per sensor ===== --}}
        <div class="card">
            <div class="card-body">
                <div class="an-head">
                    <div><h4>Ringkasan per sensor</h4><div class="sub">Periode terpilih · sensor dengan anomali terbanyak di atas</div></div>
                    <a class="btn btn-sm btn-light" id="download-raw" href="#"><i class="mdi mdi-download me-1"></i>Unduh data mentah (CSV)</a>
                </div>
                <div class="table-responsive">
                    <table class="table an-table an-sum mb-0">
                        <thead>
                            <tr>
                                <th>Kereta · Gerbong</th>
                                <th class="n">Suhu (°C)</th>
                                <th class="n">Kelembapan (%)</th>
                                <th class="n">Kebisingan (dB)</th>
                                <th class="n">Tegangan (V)</th>
                                <th class="n">Di luar batas</th>
                                <th class="n">Offline</th>
                                <th>Data terakhir</th>
                            </tr>
                        </thead>
                        <tbody id="sensor-summary"><tr><td colspan="8" class="an-empty">Memuat…</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script src="{{ URL::asset('build/libs/apexcharts/apexcharts.min.js') }}"></script>

<script>
{
    // Satu sensor per grafik (satu satuan, satu sumbu). Warna kategori dengan urutan tetap
    // dan mengikuti kereta/sensornya, bukan urutan tampil.
    const PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    const METRICS = {
        temperature: { label: 'Suhu', unit: '°C' },
        humidity:    { label: 'Kelembapan', unit: '%' },
        noise:       { label: 'Kebisingan', unit: 'dB' },
        voltage:     { label: 'Tegangan', unit: 'V' },
    };
    const TRAIN_ORDER = Array.from(document.querySelectorAll('#filter-train option')).map(o => o.value).filter(Boolean);
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (n, d = 1) => n === null || n === undefined || Number.isNaN(n) ? '–' : Number(n).toLocaleString('id-ID', { maximumFractionDigits: d });
    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const fmtDate = (s) => new Date(s.replace(' ', 'T')).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    const bucketText = (sec) => { const m = sec / 60; return m >= 60 ? `${m / 60} jam` : `${m} menit`; };

    let chart, data = null, metric = 'temperature';

    function place(serial) {
        const d = data?.devices?.[serial];
        if (!d) return { train: '–', car: null, key: serial };
        return { train: d.train, trainId: d.train_id, car: d.car };
    }

    /** Seri grafik: per kereta (Semua kereta) atau per sensor (satu kereta dipilih). */
    function buildSeries() {
        const perDevice = !!$('filter-train').value;
        const step = (data.bucket_seconds || (perDevice ? 0 : 300)) * 1000;
        const groups = new Map();
        (data.logs || []).forEach(l => {
            const v = l[metric];
            if (v === null || v === undefined) return;
            const serial = l.device?.serial_number;
            const p = place(serial);
            const key = perDevice ? serial : String(p.trainId ?? p.train);
            const name = perDevice ? (p.car ? `Gerbong ${p.car} · ${serial}` : serial) : p.train;
            let ts = new Date(String(l.timestamp).replace(' ', 'T')).getTime();
            if (step) ts = Math.floor(ts / step) * step;
            if (!groups.has(key)) groups.set(key, { key, name, pts: new Map() });
            const g = groups.get(key);
            const cur = g.pts.get(ts) || [0, 0];
            g.pts.set(ts, [cur[0] + Number(v), cur[1] + 1]);
        });
        const order = (k) => perDevice ? k : (TRAIN_ORDER.indexOf(k) === -1 ? 99 : TRAIN_ORDER.indexOf(k));
        return [...groups.values()]
            .sort((a, b) => perDevice ? a.key.localeCompare(b.key, 'id', { numeric: true }) : order(a.key) - order(b.key))
            .map(g => ({
                name: g.name,
                color: PALETTE[(perDevice ? [...groups.keys()].sort((a, b) => a.localeCompare(b, 'id', { numeric: true })).indexOf(g.key) : order(g.key)) % PALETTE.length],
                data: [...g.pts.entries()].sort((a, b) => a[0] - b[0]).map(([t, [s, n]]) => [t, Math.round(s / n * 100) / 100]),
            }));
    }

    function renderChart() {
        const m = METRICS[metric];
        const series = buildSeries();
        const empty = !series.length;
        $('chart-empty').style.display = empty ? 'flex' : 'none';
        $('iot-chart').style.display = empty ? 'none' : '';

        const thr = data.thresholds?.[metric] || null;
        const annotations = [];
        if (thr?.max !== null && thr?.max !== undefined) annotations.push({ y: thr.max, label: `Batas maks ${fmt(thr.max)} ${m.unit}` });
        if (thr?.min !== null && thr?.min !== undefined) annotations.push({ y: thr.min, label: `Batas min ${fmt(thr.min)} ${m.unit}` });

        // Pastikan garis batas ikut terlihat walau data jauh di bawah/atas batas.
        const vals = series.flatMap(s => s.data.map(p => p[1]));
        let lo = Math.min(...vals, ...annotations.map(a => a.y)), hi = Math.max(...vals, ...annotations.map(a => a.y));
        const pad = Math.max(1, (hi - lo) * 0.08);

        const perDevice = !!$('filter-train').value;
        const scope = perDevice ? $('filter-train').selectedOptions[0].text + ' · per sensor' : 'Per kereta (rata-rata sensor di kereta itu)';
        $('chart-sub').textContent = `${m.label} (${m.unit}) · ${scope}${data.bucket_seconds ? ' · rata-rata per ' + bucketText(data.bucket_seconds) : ''}`;

        chart.updateOptions({
            series,
            colors: series.map(s => s.color),
            yaxis: {
                min: vals.length ? Math.floor(lo - pad) : undefined, max: vals.length ? Math.ceil(hi + pad) : undefined,
                tickAmount: 5, forceNiceScale: true,
                labels: { formatter: (v) => fmt(v, 0), style: { colors: '#6b7280' } },
                title: { text: `${m.label} (${m.unit})`, style: { color: '#6b7280', fontWeight: 500 } },
            },
            tooltip: { shared: true, x: { format: 'dd MMM yyyy, HH:mm' }, y: { formatter: (v) => v === null || v === undefined ? '–' : `${fmt(v)} ${m.unit}` } },
            annotations: { yaxis: annotations.map(a => ({
                y: a.y, borderColor: '#dc2626', strokeDashArray: 5, opacity: .8,
                label: { text: a.label, position: 'left', textAnchor: 'start', offsetX: 6, borderWidth: 0, style: { background: 'rgba(220,38,38,.09)', color: '#b91c1c', fontSize: '11px', fontWeight: 600 } },
            })) },
        }, false, false);
    }

    function renderKpi() {
        const s = data.range_stats || {};
        const set = (k, avg, unit) => {
            $('avg-' + k).innerHTML = data.total_points && avg != null ? `${fmt(avg)}<small>${unit}</small>` : '–';
            const r = s[k];
            $('rng-' + k).textContent = data.total_points && r && r.min !== null ? `min ${fmt(r.min)} · maks ${fmt(r.max)} ${unit}` : 'Tidak ada data';
        };
        set('temperature', data.avg_temperature, '°C');
        set('humidity', data.avg_humidity, '%');
        set('noise', data.avg_noise, 'dB');
        set('voltage', data.avg_voltage, 'V');
        const by = data.anomaly_by_sensor || {};
        const thr = (by.temperature || 0) + (by.humidity || 0) + (by.noise || 0) + (by.voltage || 0);
        $('anomali-count').textContent = fmt(data.anomaly_count, 0);
        $('anomali-split').textContent = `${fmt(thr, 0)} di luar batas · ${fmt(data.anomaly_offline || 0, 0)} offline`;
    }

    function renderAnomalies() {
        const by = data.anomaly_by_sensor || {};
        const rows = [
            ['Suhu', by.temperature || 0, '#dc2626'], ['Kelembapan', by.humidity || 0, '#dc2626'],
            ['Kebisingan', by.noise || 0, '#dc2626'], ['Tegangan', by.voltage || 0, '#dc2626'], ['Sensor offline', data.anomaly_offline || 0, '#9ca3af'],
        ];
        const max = Math.max(1, ...rows.map(r => r[1]));
        const total = data.anomaly_count || 0;
        $('anomali-pie').innerHTML = `
            <div class="total"><b class="num">${fmt(total, 0)}</b><span>kejadian</span></div>
            ${total === 0 ? '<div class="an-ok"><i class="mdi mdi-check-circle-outline"></i>Tidak ada anomali pada periode ini.</div>' : ''}
            <ul>${rows.map(([label, n, c]) => `<li><div class="row1"><span>${label}</span><b class="num">${fmt(n, 0)}</b></div>
                <div class="bar" role="img" aria-label="${label}: ${n}"><i style="--c:${c};width:${n ? Math.max(2, n / max * 100) : 0}%"></i></div></li>`).join('')}</ul>
            <p class="note">Di luar batas = nilai melewati threshold sensor. Offline = sensor berhenti mengirim data.</p>`;
    }

    const ago = (iso) => {
        if (!iso) return 'belum pernah';
        const m = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
        if (m < 1) return 'baru saja';
        if (m < 60) return m + ' mnt lalu';
        if (m < 1440) return Math.floor(m / 60) + ' jam lalu';
        return Math.floor(m / 1440) + ' hari lalu';
    };

    function renderSummary() {
        const rows = data.sensor_summary || [];
        const cell = (v, unit) => v.avg === null
            ? '<td class="n">–</td>'
            : `<td class="n"><b>${fmt(v.avg)}</b><small>${fmt(v.min)} – ${fmt(v.max)}</small></td>`;
        const cnt = (n, cls) => `<span class="cnt ${n ? cls : 'zero'}">${fmt(n, 0)}</span>`;
        $('sensor-summary').innerHTML = rows.length ? rows.map(r => {
            const stale = !r.last_seen || (Date.now() - new Date(r.last_seen).getTime()) > 10 * 60000;
            return `<tr>
                <td><div class="src">${esc(r.train)}${r.car ? ' · Gerbong ' + esc(r.car) : ''}</div><div class="dev">${esc(r.serial)}</div></td>
                ${cell(r.temperature)}${cell(r.humidity)}${cell(r.noise)}${cell(r.voltage)}
                <td class="n">${cnt(r.threshold, 'bad')}</td><td class="n">${cnt(r.offline, 'off')}</td>
                <td class="seen ${stale ? 'stale' : ''}" title="${esc(r.last_seen ?? '')}">${esc(ago(r.last_seen))}</td></tr>`;
        }).join('') : '<tr><td colspan="8" class="an-empty">Belum ada sensor untuk kereta ini.</td></tr>';

        const url = new URL("{{ route('reports.range.download') }}", location.origin);
        url.searchParams.set('from', $('start-date').value);
        url.searchParams.set('to', $('end-date').value);
        $('download-raw').href = url.toString();
    }

    async function loadAnalytics() {
        $('analytics-note').textContent = 'Memuat data…';
        try {
            const res = await axios.get("{{ route('analytics.iot.data') }}", {
                params: { train_id: $('filter-train').value, start: $('start-date').value, end: $('end-date').value },
            });
            data = res.data;
            if (!$('start-date').value && data.range) $('start-date').value = data.range.start.slice(0, 10);
            if (!$('end-date').value && data.range) $('end-date').value = data.range.end.slice(0, 10);
            $('analytics-note').innerHTML = data.range
                ? `${esc(fmtDate(data.range.start))} – ${esc(fmtDate(data.range.end))}<br>${fmt(data.total_points, 0)} pembacaan`
                : '';
            renderKpi();
            renderChart();
            renderAnomalies();
            renderSummary();
        } catch (err) {
            console.error(err);
            $('analytics-note').textContent = 'Gagal memuat data. Coba muat ulang halaman.';
        }
    }
    window.loadAnalytics = loadAnalytics;

    function setPreset(days) {
        const end = new Date();
        const start = new Date();
        start.setDate(end.getDate() - (days - 1));
        $('start-date').value = iso(start);
        $('end-date').value = iso(end);
        document.querySelectorAll('#preset button').forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.days) === days)));
    }

    document.addEventListener('DOMContentLoaded', () => {
        chart = new ApexCharts($('iot-chart'), {
            chart: { type: 'line', height: 360, fontFamily: 'inherit', animations: { enabled: false },
                     zoom: { type: 'x', enabled: true, autoScaleYaxis: false },
                     toolbar: { show: true, tools: { download: false, selection: false, zoom: true, zoomin: false, zoomout: false, pan: false, reset: true } } },
            series: [],
            stroke: { curve: 'straight', width: 2 },
            markers: { size: 0, hover: { size: 5 } },
            dataLabels: { enabled: false },
            grid: { borderColor: 'rgba(148,163,184,.25)', strokeDashArray: 4, padding: { left: 8, right: 8 } },
            xaxis: { type: 'datetime', labels: { datetimeUTC: false, style: { colors: '#6b7280' },
                     datetimeFormatter: { year: 'yyyy', month: 'MMM yyyy', day: 'dd MMM', hour: 'HH:mm' } },
                     axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
            legend: { position: 'top', horizontalAlign: 'left', fontSize: '13px', itemMargin: { horizontal: 10 } },
            noData: { text: 'Memuat…', style: { color: '#6b7280' } },
        });
        chart.render();

        $('metric').addEventListener('click', (e) => {
            const b = e.target.closest('button[data-metric]');
            if (!b || !data) return;
            metric = b.dataset.metric;
            document.querySelectorAll('#metric button').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
            renderChart();
        });
        $('preset').addEventListener('click', (e) => {
            const b = e.target.closest('button[data-days]');
            if (!b) return;
            setPreset(Number(b.dataset.days));
            loadAnalytics();
        });
        ['start-date', 'end-date'].forEach(id => $(id).addEventListener('change', () => {
            document.querySelectorAll('#preset button').forEach(b => b.setAttribute('aria-pressed', 'false'));
            loadAnalytics();
        }));
        $('filter-train').addEventListener('change', loadAnalytics);

        setPreset(7);
        loadAnalytics();
    });
}
</script>
@endsection
