<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TrainManagement\TrainConfig;

class DashboardController extends Controller
{
    public function index(Request $request, \App\Services\Iot\RealtimeBoard $board)
    {
        // Halaman Monitoring Realtime: data awal dirender langsung (tanpa layar kosong),
        // lalu diperbarui berkala lewat /api/monitoring/board.
        return view('pages.dashboard.realtime', [
            'trains' => TrainConfig::orderBy('name')->get(['id', 'name']),
            'board'  => $board->build(),
        ]);
    }
}
