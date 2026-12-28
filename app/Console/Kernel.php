<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Register Artisan custom commands.
     */
    protected $commands = [
        \App\Console\Commands\PullMasterItems::class,
        \App\Console\Commands\PullMasterOperators::class,
        \App\Console\Commands\PullMasterMachines::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * Note: In Laravel 12, the active schedule is defined in bootstrap/app.php (withSchedule).
     * Keep this method empty to avoid duplicate/conflicting schedule definitions.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Active schedule is configured in bootstrap/app.php
    }

    /**
     * Register commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
