<?php

namespace App\Console\Commands;

use App\Models\General\Device;
use App\Models\General\MqttSetting;
use App\Models\TrainManagement\TrainCars;
use App\Models\TrainManagement\TrainConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daftarkan semua sensor satu kereta sekaligus.
 *
 * Contoh:
 *   php artisan iot:device-add lrt1 --train="LRV 1"
 *   php artisan iot:device-add lrt5 --train=3 --sensors=train1-1,train1-2 --interval=20 --dry-run
 *
 * Hasil per sensor: device "<kereta>:<sensor>" (mis. lrt1:train1-1) dengan topic
 * "sensor/<kereta>". Gerbong mengikuti nomor sensor, --per-car sensor per gerbong
 * (default 2): train1-1 & train1-2 -> Gerbong 1, train1-3 & train1-4 -> Gerbong 2.
 * Satu MQTT setting per topic (dibuat jika belum ada).
 */
class AddTrainDevices extends Command
{
    protected $signature = 'iot:device-add
                            {kereta : Nama kereta di topic, mis. lrt1}
                            {--train= : ID atau nama kereta di menu Train Config}
                            {--sensors=4 : Jumlah sensor (train1-1..train1-N) atau daftar nama dipisah koma}
                            {--topic= : Topic MQTT (default: sensor/<kereta>)}
                            {--per-car=2 : Jumlah sensor per gerbong}
                            {--interval=20 : Jeda simpan per topic (detik)}
                            {--broker-ip= : Default: sama dengan device terakhir}
                            {--broker-port= : Default: sama dengan device terakhir}
                            {--type= : Default: sama dengan device terakhir}
                            {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Daftarkan semua sensor satu kereta (device + MQTT setting) sekaligus';

    public function handle(): int
    {
        $kereta = strtolower(trim($this->argument('kereta')));
        if (! preg_match('/^[a-z0-9_-]+$/', $kereta)) {
            $this->error("Nama kereta '{$kereta}' hanya boleh huruf, angka, - dan _.");

            return self::FAILURE;
        }

        $train = $this->findTrain();
        if (! $train) {
            return self::FAILURE;
        }

        $topic    = $this->option('topic') ?: "sensor/{$kereta}";
        $interval = max(1, (int) $this->option('interval'));
        $template = Device::latest('id')->first(['broker_ip', 'broker_port', 'type']);
        $broker   = [
            'broker_ip'   => $this->option('broker-ip') ?: $template?->broker_ip ?: '127.0.0.1',
            'broker_port' => $this->option('broker-port') ?: $template?->broker_port ?: '1883',
            'type'        => $this->option('type') ?: $template?->type ?: 'noise',
        ];

        $cars   = TrainCars::where('train_id', $train->id)->pluck('id', 'car_number');
        $perCar = max(1, (int) $this->option('per-car'));
        $rows   = [];

        foreach ($this->sensorNames() as $i => $sensor) {
            $serial = "{$kereta}:{$sensor}";
            $carNo  = $this->carNumber($sensor, $i, $perCar);
            $carId  = $cars[$carNo] ?? null;
            $exists = Device::where('serial_number', $serial)->exists();

            $rows[] = [
                'serial' => $serial,
                'name'   => "{$kereta} {$sensor}",
                'car_id' => $carId,
                'car'    => $carId ? "Gerbong {$carNo}" : "- (Gerbong {$carNo} belum ada di Train Config)",
                'status' => $exists ? 'sudah ada, dilewati' : 'baru',
            ];
        }

        $this->info("Kereta: {$train->name} (id {$train->id}) · topic {$topic} · broker {$broker['broker_ip']}:{$broker['broker_port']}");
        $this->table(['Nama sensor (serial)', 'Nama device', 'Gerbong', 'Status'],
            array_map(fn($r) => [$r['serial'], $r['name'], $r['car'], $r['status']], $rows));

        $setting = MqttSetting::where('topic', $topic)->first();
        $this->line($setting
            ? "MQTT setting topic {$topic} sudah ada (interval {$setting->interval} detik)."
            : "MQTT setting baru: topic {$topic}, interval {$interval} detik.");

        if ($this->option('dry-run')) {
            $this->warn('Dry run: belum ada yang disimpan.');

            return self::SUCCESS;
        }

        $created = 0;
        DB::transaction(function () use ($rows, $train, $topic, $broker, $interval, $setting, &$created) {
            $first = null;

            foreach ($rows as $r) {
                if ($r['status'] !== 'baru') {
                    continue;
                }

                $device = Device::create([
                    'name'          => $this->uniqueName($r['name']),
                    'serial_number' => $r['serial'],
                    'status'        => 'offline',
                    'topic'         => $topic,
                    'user_id'       => null,
                    'car_id'        => $r['car_id'],
                    'train_id'      => $train->id,
                    ...$broker,
                ]);
                $first ??= $device;
                $created++;
            }

            // Satu setting per topic: subscriber.js membuka satu koneksi per setting.
            if (! $setting && $first) {
                MqttSetting::create(['topic' => $topic, 'device_id' => (string) $first->id, 'interval' => $interval]);
            }
        });

        $this->info("{$created} device baru didaftarkan.");
        if ($created > 0) {
            $this->line('Restart subscriber agar topic baru di-subscribe: sudo -iu vmlrt pm2 restart subscriber');
        }

        return self::SUCCESS;
    }

    private function findTrain(): ?TrainConfig
    {
        $value = trim((string) $this->option('train'));
        if ($value === '') {
            $this->error('Wajib isi --train (ID atau nama kereta). Pilihan:');
            $this->table(['ID', 'Nama'], TrainConfig::orderBy('id')->get(['id', 'name'])->toArray());

            return null;
        }

        $train = ctype_digit($value)
            ? TrainConfig::find((int) $value)
            : TrainConfig::whereRaw('LOWER(name) = ?', [strtolower($value)])->first();

        if (! $train) {
            $this->error("Kereta '{$value}' tidak ditemukan. Pilihan:");
            $this->table(['ID', 'Nama'], TrainConfig::orderBy('id')->get(['id', 'name'])->toArray());
        }

        return $train;
    }

    /** @return list<string> */
    /** Nomor gerbong dari nomor di akhir nama sensor (train1-3 -> 3), atau urutannya. */
    private function carNumber(string $sensor, int $index, int $perCar): int
    {
        $n = preg_match('/(\d+)$/', $sensor, $m) ? (int) $m[1] : $index + 1;

        return (int) ceil(max(1, $n) / $perCar);
    }

    private function sensorNames(): array
    {
        $opt = trim((string) $this->option('sensors'));

        if (ctype_digit($opt)) {
            return array_map(fn($n) => "train1-{$n}", range(1, max(1, (int) $opt)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $opt))));
    }

    private function uniqueName(string $name): string
    {
        $candidate = $name;
        for ($n = 2; Device::where('name', $candidate)->exists(); $n++) {
            $candidate = "{$name} ({$n})";
        }

        return $candidate;
    }
}
