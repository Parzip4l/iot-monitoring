<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\General\Device;
use App\Models\General\BrokerLog;
use App\Models\TrainManagement\TrainConfig;
use App\Models\TrainManagement\TrainCars;
use Illuminate\Support\Facades\DB;
use App\Models\General\Anomaly;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
{
    // Ambil semua broker terakhir per IP:PORT
    $lastLogs = BrokerLog::select('broker_logs.*')
        ->join(DB::raw('(SELECT broker_ip, broker_port, MAX(created_at) as last_time 
                         FROM broker_logs 
                         GROUP BY broker_ip, broker_port) as t'), function($join) {
            $join->on('broker_logs.broker_ip', '=', 't.broker_ip')
                ->on('broker_logs.broker_port', '=', 't.broker_port')
                ->on('broker_logs.created_at', '=', 't.last_time');
        })
        ->get()
        ->keyBy(fn($log) => $log->broker_ip . ':' . $log->broker_port);
    
    // Status device dari devices.last_seen_at (definisi yang sama dengan realtime & scheduler).
    // Sebelumnya dihitung dari status broker per IP:PORT, sehingga semua device di broker
    // yang sama dianggap online walaupun device-nya sendiri mati.
    $totalDevice   = Device::count();
    $deviceOnline  = Device::online()->count();
    $deviceOffline = $totalDevice - $deviceOnline;

    // Kereta aktif = kereta yang punya minimal 1 device online.
    $keretaAktif = Device::online()->whereNotNull('train_id')->distinct()->count('train_id');


    // Status sistem: kalau semua broker gagal connect → Disconnected
    $statusSistem = 'Disconnected';
    // Perbaikan: Cek apakah $lastLogs tidak kosong sebelum looping
    if ($lastLogs->isNotEmpty()) {
        foreach ($lastLogs as $log) {
            if ($log->status === 'connected') {
                $statusSistem = 'Connected';
                break;
            }
        }
    }

    // 💡 PENAMBAHAN KODE DI SINI
    // Ambil semua data kereta untuk slider di view
    $trains = TrainConfig::all()->sortBy('name', SORT_NATURAL)->values();
    $alertTerbaru = Anomaly::with(['device', 'device.train', 'device.cars'])
        ->latest()
        ->take(10)
        ->get();

    return view('pages.dashboard.realtime', [
        'keretaAktif'   => $keretaAktif,
        'deviceOnline'  => $deviceOnline,
        'deviceOffline' => $deviceOffline,
        'totalDevice'   => $totalDevice,
        'statusSistem'  => $statusSistem,
        'trains'        => $trains,
        'alertTerbaru' => $alertTerbaru,
    ]);
}

}
