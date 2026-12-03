<?php

namespace App\Http\Controllers\Log;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\General\MqttLog;
use App\Models\General\Device;

class LogController extends Controller
{
    /**
     * Daftar log data sensor (MQTT)
     */
    public function index(Request $request)
    {
        $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to'   => 'nullable|date_format:Y-m-d',
        ]);

        $query = MqttLog::query();

        // Filter device
        if ($request->device_id) {
            $query->where('device_id', $request->device_id);
        }

        // Filter tanggal (created_at: waktu server, ter-index)
        if ($request->from && $request->to) {
            $query->whereBetween('created_at', [$request->from . ' 00:00:00', $request->to . ' 23:59:59']);
        }

        // Batasi baris per halaman (sebelumnya 5000 baris sekaligus); navigasi halaman ada di view.
        $log = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(500)->withQueryString();

        $devices = Device::all();

        return view('pages.log.index', compact('log', 'devices'));
    }
}
