@extends('layouts.master')
@section('title', 'Log Data Sensor')
@section('css')
    <style>
        .lg { --line:var(--bs-border-color); --mut:var(--bs-secondary-color); --bad:#dc2626; }
        .lg .card { border:1px solid var(--line); box-shadow:0 1px 2px rgba(16,24,40,.04); border-radius:12px; margin-bottom:20px; }
        .lg-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px 20px; padding:18px 20px; border:1px solid var(--line); border-radius:12px 12px 0 0; background:var(--bs-body-bg); margin:4px 0 0; }
        .lg-top { margin-bottom:20px; }
        .lg-top .card { border-top:0; border-radius:0 0 12px 12px; margin-bottom:0; box-shadow:0 1px 2px rgba(16,24,40,.04); }
        .lg-top .lg-filter { background:var(--bs-body-bg); border-radius:0 0 12px 12px; }
        .lg-eyebrow { font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#E76325; }
        .lg-head h2 { font-size:24px; font-weight:600; letter-spacing:-.015em; margin:4px 0 2px; }
        .lg-head .sub { color:var(--mut); font-size:13.5px; margin:0; }
        .lg-head .btn { height:38px; display:inline-flex; align-items:center; gap:6px; font-size:13.5px; font-weight:500; }

        .lg-filter { display:flex; flex-wrap:wrap; align-items:flex-end; gap:14px 16px; padding:16px 20px; }
        .lg-filter label { display:block; font-size:12px; font-weight:600; color:var(--mut); margin-bottom:6px; }
        .lg-filter .f-train { width:180px; }
        .lg-filter .f-dev { width:260px; }
        .lg-filter .f-date { width:160px; }
        .lg-filter .acts { display:flex; gap:8px; margin-left:auto; }
        .lg-filter .btn { height:38px; font-size:13.5px; font-weight:500; }

        .lg-bar { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px 16px; padding:14px 20px; border-bottom:1px solid var(--line); }
        .lg-bar .count { font-size:13.5px; color:var(--mut); }
        .lg-bar .count b { color:var(--bs-body-color); font-weight:600; }
        .lg-bar .pp { display:flex; align-items:center; gap:8px; font-size:13px; color:var(--mut); }
        .lg-bar .pp select { width:auto; height:32px; padding-top:0; padding-bottom:0; font-size:13px; }
        .lg-key { display:inline-flex; align-items:center; gap:6px; font-size:12.5px; color:var(--mut); }
        .lg-key i { width:8px; height:8px; border-radius:50%; background:var(--bad); }

        .lg-table { font-size:13.5px; margin:0; --bs-table-bg:transparent; }
        .lg-table thead th { font-size:12px; font-weight:600; color:var(--mut); text-transform:uppercase; letter-spacing:.03em; background:var(--bs-tertiary-bg); border:0 !important; white-space:nowrap; padding:10px 16px; }
        .lg .lg-table.table > tbody > tr > td { background-color:transparent; border-color:var(--line); vertical-align:middle; padding:10px 16px; }
        .lg .lg-table.table > tbody > tr:hover > td { background-color:var(--bs-tertiary-bg); }
        .lg-table .n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .lg-table .u { color:var(--mut); margin-left:2px; }
        .lg-table .t { white-space:nowrap; }
        .lg-table .t b { font-weight:500; font-variant-numeric:tabular-nums; }
        .lg-table .t small, .lg-table .p small { display:block; color:var(--mut); font-size:12px; }
        .lg-table .p b { font-weight:600; }
        .lg-table .p { min-width:180px; }
        .lg-table .out { color:var(--bad); font-weight:600; }
        .lg-table .out .u { color:inherit; opacity:.8; }
        .lg-table .na { color:var(--mut); }
        .lg-empty { padding:48px 20px; text-align:center; color:var(--mut); }
        .lg-empty i { font-size:32px; display:block; margin-bottom:8px; opacity:.6; }
        .lg-pages { padding:14px 20px; border-top:1px solid var(--line); }
        .lg-pages nav > div:first-child { display:none !important; }
        .lg-pages .pagination { margin:0; flex-wrap:wrap; }
        .lg-pages nav p { margin:0; }

        .lg-dl { width:300px; padding:6px 0; }
        .lg-dl form { padding:10px 16px; }
        .lg-dl label { font-size:12px; font-weight:600; color:var(--mut); margin-bottom:6px; display:block; }
        .lg-dl .row-in { display:flex; gap:8px; }
        .lg-dl .row-in .form-control { min-width:0; }
        .lg-dl .btn { white-space:nowrap; }

        @media (max-width:767.98px) {
            .lg-head h2 { font-size:20px; }
            .lg-head { padding:16px 14px; }
            .lg-filter { padding:14px; }
            .lg-filter > div { width:100%; }
            .lg-filter .f-train, .lg-filter .f-dev { width:100%; }
            .lg-filter .dates { display:flex; gap:8px; }
            .lg-filter .dates > div { flex:1; }
            .lg-filter .f-date { width:100%; }
            .lg-filter .acts { margin-left:0; }
            .lg-filter .acts .btn { flex:1; }
            .lg-bar, .lg-pages { padding:12px 14px; }
            .lg .lg-table.table > tbody > tr > td, .lg-table thead th { padding:9px 12px; }
        }
    </style>
@endsection
@section('content')
@php
    $fmt = fn($v, $dec = 1) => $v === null || $v === '' ? null : number_format((float) $v, $dec, ',', '.');
    $isOut = function ($serial, $sensor, $v) use ($thresholds) {
        if ($v === null) return false;
        $t = $thresholds->get($serial)?->get($sensor);
        if (!$t) return false;
        return ($t->min_value !== null && $v < $t->min_value) || ($t->max_value !== null && $v > $t->max_value);
    };
    $cols = [['temperature', 'Suhu', '°C'], ['humidity', 'Kelembapan', '%'], ['noise', 'Kebisingan', 'dB']];
@endphp
<div class="lg">
  <div class="lg-top">
    <div class="lg-head">
        <div>
            <div class="lg-eyebrow">Analytics</div>
            <h2>Log Data Sensor</h2>
            <p class="sub">Data mentah dari setiap sensor, terbaru di atas. Disimpan 90 hari.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.daily') }}" class="btn btn-light border"><i class="mdi mdi-file-chart-outline"></i> Laporan harian</a>
            <div class="dropdown">
                <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="mdi mdi-download-outline"></i> Unduh CSV
                </button>
                <div class="dropdown-menu dropdown-menu-end lg-dl">
                    <form action="{{ route('reports.daily.download') }}" method="GET">
                        <label>Satu hari</label>
                        <div class="row-in">
                            <input type="date" name="date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
                            <button type="submit" class="btn btn-sm btn-light border">Unduh</button>
                        </div>
                    </form>
                    <div class="dropdown-divider"></div>
                    <form action="{{ route('reports.monthly.download') }}" method="GET">
                        <label>Satu bulan</label>
                        <div class="row-in">
                            <input type="month" name="month" class="form-control form-control-sm" value="{{ now()->format('Y-m') }}" required>
                            <button type="submit" class="btn btn-sm btn-light border">Unduh</button>
                        </div>
                    </form>
                    <div class="dropdown-divider"></div>
                    <form action="{{ route('reports.range.download') }}" method="GET">
                        <label>Rentang tanggal</label>
                        <div class="row-in mb-2">
                            <input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}" required aria-label="Dari">
                            <input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}" required aria-label="Sampai">
                        </div>
                        <button type="submit" class="btn btn-sm btn-light border w-100">Unduh rentang</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <form method="GET" class="lg-filter" id="lg-filter">
            <div class="f-train">
                <label for="f-train">Kereta</label>
                <select name="train_id" id="f-train" class="form-select">
                    <option value="">Semua kereta</option>
                    @foreach ($trains as $t)
                        <option value="{{ $t->id }}" @selected((string) request('train_id') === (string) $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="f-dev">
                <label for="f-dev">Sensor</label>
                <select name="device_id" id="f-dev" class="form-select">
                    <option value="">Semua sensor</option>
                    @foreach ($devices->groupBy(fn($d) => $d->train->name ?? 'Tanpa kereta') as $train => $group)
                        <optgroup label="{{ $train }}" data-train="{{ $group->first()->train_id }}">
                            @foreach ($group as $d)
                                <option value="{{ $d->serial_number }}" data-train="{{ $d->train_id }}" @selected(request('device_id') === $d->serial_number)>
                                    {{ $d->cars?->car_number ? 'Gerbong '.$d->cars->car_number.' · ' : '' }}{{ $d->serial_number }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="dates d-flex gap-3">
                <div class="f-date">
                    <label for="f-from">Dari</label>
                    <input type="date" name="from" id="f-from" class="form-control" value="{{ request('from') }}" max="{{ today()->toDateString() }}">
                </div>
                <div class="f-date">
                    <label for="f-to">Sampai</label>
                    <input type="date" name="to" id="f-to" class="form-control" value="{{ request('to') }}" max="{{ today()->toDateString() }}">
                </div>
            </div>
            <input type="hidden" name="per_page" value="{{ request('per_page') }}" id="f-pp">
            <div class="acts">
                @if ($filtered)
                    <a href="{{ route('log.index') }}" class="btn btn-light border">Reset</a>
                @endif
                <button type="submit" class="btn btn-primary px-4">Terapkan</button>
            </div>
        </form>
    </div>
  </div>

    <div class="card">
        <div class="lg-bar">
            <div class="count">
                @if ($log->total())
                    <b>{{ number_format($log->total(), 0, ',', '.') }}</b> data · menampilkan {{ number_format($log->firstItem(), 0, ',', '.') }}–{{ number_format($log->lastItem(), 0, ',', '.') }}
                @else
                    Tidak ada data
                @endif
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="lg-key"><i></i> Di luar batas</span>
                <label class="pp mb-0">Per halaman
                    <select class="form-select" id="pp-select">
                        @foreach ($perPageOptions as $n)
                            <option value="{{ $n }}" @selected($log->perPage() === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </div>
        @if ($log->isEmpty())
            <div class="lg-empty">
                <i class="mdi mdi-database-search-outline"></i>
                {{ $filtered ? 'Tidak ada data untuk filter ini.' : 'Belum ada data sensor.' }}
            </div>
        @else
            <div class="table-responsive">
                <table class="table lg-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Lokasi</th>
                            <th class="n">Suhu</th>
                            <th class="n">Kelembapan</th>
                            <th class="n">Kebisingan</th>
                            <th class="n">Tegangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($log as $l)
                            @php $dev = $bySerial->get($l->device_id); @endphp
                            <tr>
                                <td class="t"><b>{{ $l->created_at->format('H:i:s') }}</b><small>{{ $l->created_at->translatedFormat('j M Y') }}</small></td>
                                <td class="p">
                                    @if ($dev)
                                        <b>{{ $dev->train->name ?? 'Tanpa kereta' }}{{ $dev->cars?->car_number ? ' · Gerbong '.$dev->cars->car_number : '' }}</b>
                                    @else
                                        <b class="text-muted">Tidak terdaftar</b>
                                    @endif
                                    <small>{{ $l->device_id }}</small>
                                </td>
                                @foreach ($cols as [$key, $name, $unit])
                                    @php $v = $l->{$key}; $out = $isOut($l->device_id, $key, $v === null ? null : (float) $v); @endphp
                                    <td class="n {{ $out ? 'out' : '' }}" @if ($out) title="{{ $name }} di luar batas" @endif>
                                        @if ($fmt($v) === null)
                                            <span class="na">–</span>
                                        @else
                                            {{ $fmt($v) }}<span class="u">{{ $unit }}</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="n">
                                    @if ($fmt($l->voltage, 2) === null)
                                        <span class="na">–</span>
                                    @else
                                        {{ $fmt($l->voltage, 2) }}<span class="u">V</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($log->hasPages())
                <div class="lg-pages">{{ $log->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
            @endif
        @endif
    </div>
</div>
@endsection
@section('scripts')
<script>
(function () {
    const train = document.getElementById('f-train');
    const dev = document.getElementById('f-dev');
    // Daftar sensor mengikuti kereta yang dipilih.
    function syncDevices() {
        const t = train.value;
        dev.querySelectorAll('optgroup').forEach(g => { g.hidden = !!t && g.dataset.train !== t; });
        const sel = dev.selectedOptions[0];
        if (t && sel && sel.dataset.train && sel.dataset.train !== t) dev.value = '';
    }
    train.addEventListener('change', syncDevices);
    syncDevices();
    document.getElementById('pp-select').addEventListener('change', function () {
        document.getElementById('f-pp').value = this.value;
        document.getElementById('lg-filter').submit();
    });
})();
</script>
@endsection
