<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melindungi endpoint API dengan API key (config services.ingest.key / env INGEST_API_KEY).
 * Key dikirim lewat header `X-API-Key: <key>` atau `Authorization: Bearer <key>`.
 *
 * Mode `allow_session`: user yang sudah login lewat web juga diizinkan (untuk dashboard).
 *
 * Fail-closed: selama key belum diset, hanya proses di server itu sendiri (127.0.0.1 / ::1,
 * mis. subscriber MQTT) yang diterima. Request dari luar selalu ditolak.
 */
class VerifyIngestApiKey
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        if ($mode === 'allow_session' && Auth::guard('web')->check()) {
            return $next($request);
        }

        $expected = (string) config('services.ingest.key');

        if ($expected === '') {
            if ($this->isLocal($request)) {
                if (Cache::add('ingest_api_key_missing_warned', true, now()->addHour())) {
                    Log::warning('INGEST_API_KEY belum diset: endpoint API hanya menerima request dari server ini sendiri.');
                }

                return $next($request);
            }
        } else {
            $given = (string) ($request->header('X-API-Key') ?: $request->bearerToken());

            if ($given !== '' && hash_equals($expected, $given)) {
                return $next($request);
            }
        }

        return response()->json(['error' => 'Unauthorized'], 401);
    }

    /**
     * Memakai alamat koneksi asli (REMOTE_ADDR), bukan X-Forwarded-For yang bisa dipalsukan.
     * Request yang diteruskan reverse proxy lokal tidak dianggap lokal.
     */
    private function isLocal(Request $request): bool
    {
        foreach (['X-Forwarded-For', 'X-Real-IP', 'Forwarded'] as $header) {
            if ($request->headers->has($header)) {
                return false;
            }
        }

        return IpUtils::checkIp((string) $request->server('REMOTE_ADDR'), ['127.0.0.0/8', '::1']);
    }
}
