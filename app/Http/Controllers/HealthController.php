<?php

namespace App\Http\Controllers;

use App\Services\Iot\HealthCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HealthController extends Controller
{
    /**
     * GET /api/health
     * - Tanpa API key: hanya {"status": "ok|degraded"} (untuk uptime monitor).
     * - Dengan X-API-Key / user login: detail setiap pemeriksaan.
     * HTTP 200 jika ok, 503 jika degraded.
     */
    public function __invoke(Request $request, HealthCheck $health)
    {
        $report = $health->run();
        $code = $report['status'] === 'ok' ? 200 : 503;

        $key = (string) config('services.ingest.key');
        $given = (string) ($request->header('X-API-Key') ?: $request->bearerToken());
        $authorized = ($key !== '' && $given !== '' && hash_equals($key, $given)) || Auth::guard('web')->check();

        return response()->json($authorized ? $report : ['status' => $report['status']], $code);
    }
}
