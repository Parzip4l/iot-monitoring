<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sinyal ringan ke dashboard: "ada data/notifikasi baru". Dashboard lalu mengambil
 * ulang ringkasan lewat API yang sudah ada, jadi payload event tetap kecil.
 */
class MonitoringUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public const READING = 'reading';
    public const ALERT   = 'alert';

    public function __construct(
        public string $type,
        public ?int $trainId,
        public ?string $device,
    ) {}

    /** Hanya broadcast jika driver realtime aktif (bukan log/null), supaya log tidak banjir. */
    public static function enabled(): bool
    {
        return in_array(config('broadcasting.default'), ['reverb', 'pusher'], true);
    }

    public static function dispatchIfEnabled(string $type, int|string|null $trainId, ?string $device): void
    {
        if (! static::enabled()) {
            return;
        }

        try {
            event(new static($type, $trainId !== null ? (int) $trainId : null, $device));
        } catch (\Throwable $e) {
            // Server websocket mati tidak boleh menggagalkan penyimpanan data sensor.
            report($e);
        }
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('monitoring')];
    }

    public function broadcastAs(): string
    {
        return 'monitoring.updated';
    }
}
