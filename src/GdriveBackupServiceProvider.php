<?php

declare(strict_types=1);

namespace Reskyu\GdriveBackup;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Reskyu\GdriveBackup\Commands\BackupDatabaseCommand;
use Reskyu\GdriveBackup\Commands\TestDriveConnectionCommand;

class GdriveBackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/gdrive-backup.php', 'gdrive-backup');

        $this->app->singleton(GoogleDriveClient::class, function (): GoogleDriveClient {
            return new GoogleDriveClient(
                clientId: (string) config('gdrive-backup.client_id', ''),
                clientSecret: (string) config('gdrive-backup.client_secret', ''),
                refreshToken: (string) config('gdrive-backup.refresh_token', ''),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/gdrive-backup.php' => config_path('gdrive-backup.php'),
            ], 'gdrive-backup-config');

            $this->commands([
                BackupDatabaseCommand::class,
                TestDriveConnectionCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! config('gdrive-backup.schedule.enabled', true)) {
                return;
            }

            $event = $schedule->command('db:backup-drive')->withoutOverlapping();
            $time = (string) config('gdrive-backup.schedule.at', '02:00');

            match (config('gdrive-backup.schedule.frequency', 'daily')) {
                'hourly' => $event->hourly(),
                'twiceDaily' => $event->twiceDaily(2, 14),
                'weekly' => $event->weeklyOn(0, $time),
                default => $event->dailyAt($time),
            };
        });
    }
}