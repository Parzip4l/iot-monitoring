<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Kirim notifikasi ke webhook (IOT_ALERT_WEBHOOK_URL). Tanpa webhook, tidak melakukan apa-apa. */
class AlertNotifier
{
    public function send(string $text): void
    {
        $url = config('iot.health.alert_webhook_url');
        if (! $url) {
            return;
        }

        try {
            Http::timeout(5)->post($url, ['text' => $text]);
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim webhook notifikasi: '.$e->getMessage());
        }
    }
}
