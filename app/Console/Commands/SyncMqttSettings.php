<?php

namespace App\Console\Commands;

use App\Models\General\Device;
use App\Models\General\MqttLog;
use App\Models\General\MqttSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncMqttSettings extends Command
{
    protected $signature = 'iot:sync-mqtt
        {topic : Topik yang sudah tercatat di devices}
        {serials* : Serial perangkat, dipisahkan spasi}
        {--interval= : Interval pengiriman dalam detik}
        {--apply : Simpan perubahan setelah seluruh perangkat lolos pemeriksaan}';

    protected $description = 'Periksa langganan MQTT dan samakan topik serta interval untuk perangkat yang dipilih';

    public function handle(): int
    {
        $topic = trim($this->argument('topic'));
        $interval = filter_var($this->option('interval'), FILTER_VALIDATE_INT);
        $window = (int) config('iot.online_window_minutes') * 60;
        if ($topic === '' || $interval < 5 || $interval >= $window) {
            $this->error("Isi topik dan --interval dalam detik, minimal 5 dan kurang dari {$window} agar perangkat tetap online.");

            return self::FAILURE;
        }

        $serials = array_unique($this->argument('serials'));
        $apply = $this->option('apply');

        return DB::transaction(function () use ($serials, $topic, $interval, $apply) {
            $devices = Device::whereIn('serial_number', $serials)
                ->when($apply, fn($q) => $q->lockForUpdate())
                ->get()->keyBy('serial_number');
            $settings = MqttSetting::whereIn('device_id', $devices->pluck('id')->map(fn($id) => (string) $id))
                ->when($apply, fn($q) => $q->lockForUpdate())
                ->get()->groupBy('device_id');

            $rows = [];
            $changes = [];
            foreach ($serials as $serial) {
                $device = $devices->get($serial);
                if (! $device || $device->topic !== $topic) {
                    $this->error("{$serial} tidak terdaftar pada topik perangkat {$topic}. Tidak ada perubahan.");

                    return self::FAILURE;
                }

                $subscriptions = $settings->get($device->id, collect());
                if ($subscriptions->count() !== 1) {
                    $this->error("{$serial} memiliki {$subscriptions->count()} pengaturan MQTT. Periksa di MQTT Setting. Tidak ada perubahan.");

                    return self::FAILURE;
                }

                $setting = $subscriptions->first();
                $last = MqttLog::where('device_id', $serial)->where('topic', $topic)->latest('id')->value('created_at');
                $setting->fill(['topic' => $topic, 'interval' => $interval]);
                if ($setting->isDirty()) {
                    $changes[] = $setting;
                }
                $rows[] = [$serial, $setting->getOriginal('topic'), $setting->getOriginal('interval'),
                    $last ?? '—', $setting->isDirty() ? 'Ubah' : 'Sesuai'];
            }

            $this->info("Target {$topic} setiap {$interval} detik");
            $this->table(['Serial', 'Topik saat ini', 'Detik', 'Data terakhir di topik target', 'Rencana'], $rows);
            if ($apply) {
                foreach ($changes as $setting) {
                    $setting->save();
                }
                $this->info(count($changes).' pengaturan MQTT diperbarui.');
            } elseif ($changes) {
                $this->warn('Pratinjau saja. Tambahkan --apply untuk menyimpan.');
            }

            return self::SUCCESS;
        });
    }
}
