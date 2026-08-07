<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Process membership renewals daily at 00:05 AM
        // - Generates renewal invoices for memberships expiring in 30 days
        // - Sends reminders at D-14, D-3, and D-0
        // - Marks expired terms as expired
        $schedule->command('membership:process-renewals')
            ->dailyAt('00:05')
            ->withoutOverlapping()
            ->onOneServer();

        $schedule->command('notices:dispatch-scheduled')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        // Process queued jobs (push notifications, emails, SMS)
        // On shared hosting (cPanel), we can't run persistent queue workers,
        // so we run the worker every minute and let it exit when empty.
        $schedule->command('queue:work --stop-when-empty --max-time=55 --tries=3 --backoff=5')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground();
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
