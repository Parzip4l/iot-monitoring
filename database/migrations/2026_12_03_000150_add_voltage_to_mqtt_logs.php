<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tegangan (V) dari RAW ADC: Volt = RAW x 1000 / 4095. NULL jika payload tidak mengirimnya.
        Schema::table('mqtt_logs', function (Blueprint $table) {
            $table->float('voltage')->nullable()->after('noise');
        });
    }

    public function down(): void
    {
        Schema::table('mqtt_logs', function (Blueprint $table) {
            $table->dropColumn('voltage');
        });
    }
};
