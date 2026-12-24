<?php

namespace App\Http\Controllers\Weight;

use App\Http\Controllers\Controller;
use App\Models\Weight\WeightMeasurement;
use App\Services\Iot\WeightAnalysis;
use App\Support\Iot\WeightPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Penimbangan kereta kosong di depo. Terpisah dari sensor operasional. */
class WeightController extends Controller
{
    /** Dipanggil weight-subscriber. */
    public function store(Request $request)
    {
        $payload = $request->validate(['payload' => 'required|string|max:4000'])['payload'];
        $parsed  = WeightPayload::parse($payload);

        if (is_string($parsed)) {
            Log::warning('Data penimbangan ditolak', ['error' => $parsed, 'payload' => $payload]);

            return response()->json(['error' => $parsed], 422);
        }

        $row = WeightMeasurement::createOrFirst(
            ['device_id' => $parsed->deviceId, 'payload_hash' => hash('sha256', $payload)],
            ['measured_at' => $parsed->deviceTime ?? now(), 'loads' => $parsed->loads, 'payload' => $payload],
        );

        return response()->json(
            ['success' => true, 'id' => $row->id, 'duplicate' => ! $row->wasRecentlyCreated],
            $row->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function index(Request $request)
    {
        $request->validate(['device' => 'nullable|string|max:100', 'id' => 'nullable|integer']);

        $devices = WeightMeasurement::query()->distinct()->orderBy('device_id')->pluck('device_id');
        $device  = $request->query('device')
            ?? WeightMeasurement::latest('measured_at')->latest('id')->value('device_id');

        // Terbaru dulu. 100 pengukuran terakhir cukup untuk dipilih dan dilihat trennya.
        $history = WeightMeasurement::where('device_id', $device)
            ->latest('measured_at')->latest('id')->limit(100)->get();

        $index   = $request->filled('id') ? $history->search(fn($m) => $m->id === $request->integer('id')) : 0;
        abort_if($index === false, 404);
        $current  = $history->get($index);
        $previous = $history->get($index + 1);

        return view('pages.weight.index', [
            'devices'  => $devices,
            'device'   => $device,
            'history'  => $history,
            'current'  => $current,
            'previous' => $previous,
            'a'        => $current ? WeightAnalysis::build($current->loads, $previous?->loads) : null,
            'unit'     => config('iot.weight_unit'),
        ]);
    }

    public function download(Request $request)
    {
        $device = $request->validate(['device' => 'required|string|max:100'])['device'];
        $rows   = WeightMeasurement::where('device_id', $device)->orderBy('measured_at')->orderBy('id');
        $keys   = $rows->clone()->get('loads')->flatMap(fn($m) => array_keys($m->loads))->unique()->sort(SORT_NATURAL)->values();

        return response()->streamDownload(function () use ($rows, $keys) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Alat', 'Waktu ukur', ...$keys, 'Total']);
            foreach ($rows->lazy() as $m) {
                fputcsv($out, [$m->device_id, $m->measured_at, ...$keys->map(fn($k) => $m->loads[$k] ?? ''), array_sum($m->loads)]);
            }
            fclose($out);
        }, 'penimbangan-'.preg_replace('/[^A-Za-z0-9]+/', '-', $device).'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Untuk membuang data percobaan. */
    public function destroy(WeightMeasurement $measurement)
    {
        $measurement->delete();

        return redirect()->route('weight.index', WeightMeasurement::where('device_id', $measurement->device_id)->exists()
            ? ['device' => $measurement->device_id] : [])->with('success', 'Pengukuran dihapus');
    }
}
