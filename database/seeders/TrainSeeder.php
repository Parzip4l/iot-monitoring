<?php

namespace Database\Seeders;

use App\Models\General\Device;
use App\Models\TrainManagement\TrainCars;
use App\Models\TrainManagement\TrainConfig;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TrainSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $train = TrainConfig::firstOrCreate(
                ['name' => 'KA Argo Bromo'],
                [
                    'description' => 'Kereta eksekutif cepat Surabaya - Jakarta',
                    'total_gerbong' => 2,
                ]
            );

            $car1 = TrainCars::firstOrCreate(
                ['train_id' => $train->id, 'car_number' => 1],
                ['car_type' => 'Eksekutif']
            );

            $car2 = TrainCars::firstOrCreate(
                ['train_id' => $train->id, 'car_number' => 2],
                ['car_type' => 'Ekonomi']
            );

            Device::firstOrCreate(['serial_number' => 'DEV-001'], [
                'name' => 'Sensor Suhu & Kelembaban',
                'status' => 'online',
                'topic' => 'train/argo-bromo/car1/suhu-humidity',
                'train_id' => $train->id,
                'car_id' => $car1->id,
            ]);

            Device::firstOrCreate(['serial_number' => 'DEV-002'], [
                'name' => 'Noise Sensor',
                'status' => 'offline',
                'topic' => 'train/argo-bromo/car2/noise',
                'train_id' => $train->id,
                'car_id' => $car2->id,
            ]);
        });
    }
}
