<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('certify:prune-import-uploads')->daily()->withoutOverlapping();
        $schedule->command('attendance:send-alerts')
            ->dailyAt('08:00')
            ->timezone(config('app.timezone', 'Africa/Algiers'))
            ->withoutOverlapping();
        $schedule->command('sales:send-unpaid-reminders')
            ->everyMinute()
            ->timezone(config('app.timezone', 'Africa/Algiers'))
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
