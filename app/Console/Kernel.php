<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;
use App\Services\Iot\HealthCheck;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Wajib: cron `* * * * * cd /path/app && php artisan schedule:run >> /dev/null 2>&1`
        // Heartbeat untuk health check: membuktikan cron scheduler berjalan.
        $schedule->call(fn() => Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String()))
            ->everyMinute()->name('iot-scheduler-heartbeat');
        $schedule->command('iot:watchdog')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('iot:check-offline')->everyMinute()->withoutOverlapping();
        $schedule->command('iot:rollup')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('iot:prune-logs')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
