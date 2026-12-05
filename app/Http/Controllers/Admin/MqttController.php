<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\General\Anomaly;
use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\MqttSetting;
use App\Models\TrainManagement\TrainConfig;
use App\Services\Iot\IngestResult;
use App\Services\Iot\SensorIngestService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MqttController extends Controller
{
    // ========== SIMPAN DATA DARI SUBSCRIBER (HTTP) ==========
    public function store(Request $request, SensorIngestService $ingest)
    {
        $validated = $request->validate([
            'topic'   => 'required|string|max:255',
            'payload' => 'required|string|max:1000',
        ]);

        $result = $ingest->ingest($validated['topic'], $validated['payload']);

        return match ($result->status) {
            IngestResult::INVALID_FORMAT => response()->json(['error' => 'Invalid payload format'], 400),
            IngestResult::UNKNOWN_DEVICE => response()->json(['error' => 'Device not found'], 404),
            IngestResult::INVALID_VALUES => response()->json(['error' => 'Invalid sensor values', 'details' => $result->errors], 422),
            default                      => response()->json(['success' => true, 'data' => $result->log]),
        };
    }


    // ========== LOAD SETTINGAN UNTUK SUBSCRIBER ==========
    public function settings()
    {
        // Ambil semua setting MQTT yang ada
        $settings = MqttSetting::with('device:id,serial_number,broker_ip,broker_port')->get();

        return response()->json([
            'success'  => true,
            'settings' => $settings,
        ]);
    }

    public function realtime(Request $request)
    {
        [$logQuery, $deviceQuery] = $this->scopedQueries($request->query('train_id'));

        $latestLog = $logQuery->clone()->latest('id')->first();

        $sensors = $logQuery->clone()
            ->orderBy('id', 'desc')
            ->take(30)
            ->get()
            ->map(fn($row) => [
                'time' => Carbon::parse($row->created_at)
                                ->setTimezone('Asia/Jakarta')
                                ->format('d M Y H:i:s'),
                'temperature' => $row->temperature,
                'humidity'    => $row->humidity,
                'noise'       => $row->noise ?? 0,
                'voltage'     => $row->voltage,
            ])
            ->reverse()
            ->values();

        // 🔹 Informasi diagram kereta (status online/offline per gerbong) dari devices.last_seen_at
        $trainsForDiagram = TrainConfig::with(['cars.devices'])->get()->map(function ($train) {
            $train->cars->each(function ($car) {
                $online = $car->devices->filter(fn(Device $d) => $d->isOnline())->count();

                $car->online_devices  = $online;
                $car->offline_devices = $car->devices->count() - $online;
            });

            return $train;
        });

        return response()->json([
            'summary' => $this->buildSummary($latestLog, $deviceQuery),
            'sensors' => $sensors,
            'diagram' => $trainsForDiagram,
        ]);
    }

    /** Status & pembacaan terakhir tiap sensor untuk halaman Monitoring Realtime. */
    public function board(Request $request, \App\Services\Iot\RealtimeBoard $board)
    {
        $trainId = $request->integer('train_id') ?: null;

        return response()->json($board->build($trainId));
    }

    public function summaryByTrain(Request $request)
    {
        $trainId = $request->query('train_id');
        [$logQuery, $deviceQuery] = $this->scopedQueries($trainId);

        // 🔥 Filter hanya data 1 hari terakhir
        $latestLog = $logQuery->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        return response()->json([
            'train_id' => $trainId,
            'summary'  => $this->buildSummary($latestLog, $deviceQuery),
        ]);
    }

    // ========== 10 ANOMALI TERBARU (NOTIFIKASI DASHBOARD) ==========
    public function latestAlerts()
    {
        $alerts = Anomaly::with(['device.train', 'device.cars'])
            ->latest()
            ->take(30)
            ->get()
            ->map(fn(Anomaly $a) => [
                'time'    => $a->created_at->format('H:i:s'),
                'at'      => $a->created_at->toIso8601String(),
                'train_id'=> $a->device->train_id ?? null,
                'train'   => $a->device->train->name ?? '-',
                'car'     => $a->device->cars->car_number ?? '-',
                'device'  => $a->device->serial_number ?? '-',
                'message' => $a->displayMessage(),
                'status'  => $a->type === Anomaly::TYPE_OFFLINE ? 'Offline' : 'Anomali',
                'badge'   => $a->type === Anomaly::TYPE_OFFLINE ? 'bg-secondary' : 'bg-warning text-dark',
            ]);

        return response()->json($alerts);
    }

    /**
     * Query log & device yang sudah difilter per kereta (atau semua jika train_id kosong).
     *
     * @return array{0: Builder, 1: Builder}
     */
    private function scopedQueries(?string $trainId): array
    {
        $logQuery    = MqttLog::query();
        $deviceQuery = Device::query();

        if ($trainId) {
            $deviceSerials = Device::whereHas('trainCar', function ($query) use ($trainId) {
                    $query->where('train_id', $trainId);
                })
                ->pluck('serial_number')
                ->toArray();

            // whereIn dengan array kosong menghasilkan kondisi yang selalu false,
            // jadi kereta tanpa device menghasilkan 0 log dan 0 device.
            $logQuery->whereIn('device_id', $deviceSerials);
            $deviceQuery->whereIn('serial_number', $deviceSerials);
        }

        return [$logQuery, $deviceQuery];
    }

    private function buildSummary(?MqttLog $latestLog, Builder $deviceQuery): array
    {
        $totalDevices = $deviceQuery->clone()->count();
        $onlineCount  = $deviceQuery->clone()->online()->count();

        $alertsToday = $totalDevices === 0 ? 0 : Anomaly::whereIn('device_id', $deviceQuery->clone()->select('id'))
            ->where('created_at', '>=', today())
            ->count();

        return [
            'temperature'  => $latestLog->temperature ?? 0,
            'humidity'     => $latestLog->humidity ?? 0,
            'noise'        => $latestLog->noise ?? 0,
            'voltage'      => $latestLog->voltage ?? null,
            'devices'      => $totalDevices,
            'alerts'       => $alertsToday,
            'connectivity' => $totalDevices === 0 ? 0 : (int) round($onlineCount / $totalDevices * 100),
        ];
    }

    // ========== REPORT CSV ==========
    // Semua report memakai created_at (waktu server, ter-index) dan di-stream per chunk
    // supaya report bulanan tidak memuat seluruh data ke memori.

    public function downloadDaily(Request $request)
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = Carbon::parse($data['date'] ?? today()->toDateString());

        return $this->streamCsv(
            "report-daily-{$date->toDateString()}.csv",
            $date->copy()->startOfDay(),
            $date->copy()->endOfDay(),
        );
    }

    public function downloadMonthly(Request $request)
    {
        $data  = $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month = Carbon::createFromFormat('Y-m-d', ($data['month'] ?? now()->format('Y-m')).'-01');

        return $this->streamCsv(
            "report-monthly-{$month->format('Y-m')}.csv",
            $month->copy()->startOfMonth(),
            $month->copy()->endOfMonth(),
        );
    }

    public function downloadRange(Request $request)
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($data['from'])->startOfDay();
        $to   = Carbon::parse($data['to'])->endOfDay();

        return $this->streamCsv(
            "report-range-{$from->toDateString()}_to_{$to->toDateString()}.csv",
            $from,
            $to,
        );
    }

    private function streamCsv(string $filename, Carbon $from, Carbon $to)
    {
        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ];

        $callback = function () use ($from, $to) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Device', 'Temperature', 'Humidity', 'Noise', 'Voltage', 'Waktu Server', 'Waktu Device']);

            MqttLog::query()
                ->whereBetween('created_at', [$from, $to])
                ->select(['id', 'device_id', 'temperature', 'humidity', 'noise', 'voltage', 'created_at', 'timestamp'])
                ->lazyById(2000)
                ->each(function ($log) use ($file) {
                    fputcsv($file, [
                        $log->device_id,
                        $log->temperature,
                        $log->humidity,
                        $log->noise,
                        $log->voltage,
                        $log->created_at,
                        $log->timestamp,
                    ]);
                });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
