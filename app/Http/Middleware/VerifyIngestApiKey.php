<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melindungi endpoint API (subscriber MQTT & konsumen eksternal) dengan API key.
 *
 * Key dikirim lewat header `X-API-Key: <key>` atau `Authorization: Bearer <key>`.
 * Nilai key diatur di env INGEST_API_KEY (config/services.php -> ingest.key).
 *
 * Parameter opsional `allow_session`: request dari user yang sudah login di web
 * (dashboard) juga diizinkan. Route yang memakainya harus juga memakai middleware `web`.
 *
 * Mode transisi: selama INGEST_API_KEY belum diisi, request tetap diloloskan dan
 * sebuah warning ditulis ke log (maks. 1x per jam) supaya subscriber yang sudah
 * berjalan tidak langsung putus saat deploy.
 */
class VerifyIngestApiKey
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $expected = (string) config('services.ingest.key');

        if ($expected === '') {
            if (Cache::add('ingest_api_key_missing_warned', true, now()->addHour())) {
                Log::warning('INGEST_API_KEY belum diset: endpoint API berjalan TANPA autentikasi.');
            }

            return $next($request);
        }

        $given = (string) ($request->header('X-API-Key') ?: $request->bearerToken());

        if ($given !== '' && hash_equals($expected, $given)) {
            return $next($request);
        }

        if ($mode === 'allow_session' && Auth::guard('web')->check()) {
            return $next($request);
        }

        return response()->json(['error' => 'Unauthorized'], 401);
    }
}
