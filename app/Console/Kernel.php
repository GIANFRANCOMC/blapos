<?php

namespace App\Console;

use App\Services\Security\HttpErrors\{HttpErrorPersistenceService};
use App\Services\Platform\HttpErrors\{HttpErrorExportService};
use Illuminate\Console\Scheduling\{Schedule};
use Illuminate\Foundation\Console\{Kernel as ConsoleKernel};

class Kernel extends ConsoleKernel {

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void {

        $schedule->call(static fn() => app(HttpErrorExportService::class)->drain())
            ->name("http-error-exports:prepare")->everyMinute()->withoutOverlapping(1);

        $schedule->call(static fn() => app(HttpErrorExportService::class)->prune())
            ->name("http-error-exports:prune")->everyFiveMinutes()->withoutOverlapping(1);

        // Every node owns its local journal. Do not use onOneServer or the synchronous queue.
        $schedule->call(static fn() => app(HttpErrorPersistenceService::class)->drain())
            ->name("http-errors:drain")
            ->everyMinute();

        $schedule->call(static fn() => app(HttpErrorPersistenceService::class)->prune())
            ->name("http-errors:prune")
            ->everyFiveMinutes()
            ->withoutOverlapping();

        $schedule->command("notifications:send-subscriptions --limit=100")
            ->everyFiveMinutes()
            ->withoutOverlapping();

        $schedule->command("subscriptions:cancel-expired")
            ->hourly()
            ->withoutOverlapping();

        $schedule->command("attendances:close-stale-customers --limit=500")
            ->hourly()
            ->withoutOverlapping();

        $schedule->command("attendances:prune-customers --limit=1000")
            ->dailyAt("03:20")
            ->withoutOverlapping();

    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void {

        $this->load(__DIR__."/Commands");

        require base_path("routes/console.php");

    }

}
