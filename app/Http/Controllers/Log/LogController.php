<?php

namespace App\Http\Controllers\Log;

use App\Http\Controllers\Controller;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\SensorThreshold;
use Illuminate\Http\Request;

class LogController extends Controller
{
    private const PER_PAGE = [50, 100, 200];

    /** Daftar data mentah sensor (mqtt_logs), terbaru di atas. */
    public function index(Request $request)
    {
        $request->validate([
            'train_id'  => 'nullable|integer',
            'device_id' => 'nullable|string|max:255',
            'from'      => 'nullable|date_format:Y-m-d',
            'to'        => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'per_page'  => 'nullable|in:'.implode(',', self::PER_PAGE),
        ]);

        $devices = Device::with(['train:id,name', 'cars:id,car_number'])->get(['id', 'name', 'serial_number', 'train_id', 'car_id'])
            ->sortBy(fn($d) => ($d->train->name ?? '~').' '.$d->serial_number, SORT_NATURAL)
            ->values();
        $trains = $devices->pluck('train')->filter()->unique('id')->sortBy('name', SORT_NATURAL)->values();

        $query = MqttLog::query();

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->device_id);
        } elseif ($request->filled('train_id')) {
            $query->whereIn('device_id', $devices->where('train_id', (int) $request->train_id)->pluck('serial_number'));
        }

        // created_at = waktu server (ter-index). Satu sisi saja juga boleh.
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->from.' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->to.' 23:59:59');
        }

        $perPage = (int) ($request->per_page ?: self::PER_PAGE[0]);
        $log = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage, ['id', 'device_id', 'temperature', 'humidity', 'noise', 'voltage', 'created_at'])
            ->withQueryString();

        // Lokasi & batas per serial, untuk menandai nilai di luar batas.
        $bySerial = $devices->keyBy('serial_number');
        $limits = SensorThreshold::whereIn('device_id', $devices->pluck('id')->map(fn($id) => (string) $id))
            ->get(['device_id', 'sensor_type', 'min_value', 'max_value'])
            ->groupBy('device_id');
        $thresholds = $devices->mapWithKeys(fn($d) => [$d->serial_number => ($limits->get((string) $d->id) ?? collect())->keyBy('sensor_type')]);

        return view('pages.log.index', [
            'log'        => $log,
            'devices'    => $devices,
            'trains'     => $trains,
            'bySerial'   => $bySerial,
            'thresholds' => $thresholds,
            'perPageOptions' => self::PER_PAGE,
            'filtered'   => $request->hasAny(['train_id', 'device_id', 'from', 'to']) && collect($request->only(['train_id', 'device_id', 'from', 'to']))->filter()->isNotEmpty(),
        ]);
    }
}
