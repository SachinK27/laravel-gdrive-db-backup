<?php

declare(strict_types=1);

namespace Reskyu\GdriveBackup\Commands;

use Illuminate\Console\Command;
use Reskyu\GdriveBackup\DatabaseDumper;
use Reskyu\GdriveBackup\GoogleDriveClient;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db:backup-drive
                            {--connection= : Override the database connection to back up}
                            {--keep= : Override how many backups to retain in Google Drive}';

    protected $description = 'Dump the database to a compressed SQL archive and upload it to Google Drive';

    public function handle(DatabaseDumper $dumper, GoogleDriveClient $drive): int
    {
        $folderId = (string) config('gdrive-backup.folder_id', '');
        if ($folderId === '') {
            $this->error('Missing GOOGLE_DRIVE_BACKUP_FOLDER_ID in your .env file.');

            return self::FAILURE;
        }

        $connection = (string) ($this->option('connection') ?: config('gdrive-backup.connection', 'mysql'));
        $prefix = (string) config('gdrive-backup.filename_prefix', 'db-backup');
        $keepLatest = $this->option('keep') !== null
            ? (int) $this->option('keep')
            : (int) config('gdrive-backup.keep_latest', 7);

        $fileName = sprintf('%s-%s-%s.sql.gz', $prefix, $connection, now()->format('Y-m-d_H-i-s'));
        $tempPath = storage_path('app/gdrive-backup-temp/' . $fileName);

        try {
            $this->info("Dumping [{$connection}] database...");
            $dumper->dumpToGzip($connection, $tempPath);

            $sizeKb = round(((int) filesize($tempPath)) / 1024, 2);
            $this->info("Uploading {$fileName} ({$sizeKb} KB) to Google Drive...");

            $uploaded = $drive->uploadFile($tempPath, $fileName, $folderId);
            $this->info("Upload complete! Drive File ID: {$uploaded['id']}");

            $pruned = $drive->pruneOldBackups($folderId, $prefix, $keepLatest);
            if ($pruned > 0) {
                $this->line("Retention cleanup: removed {$pruned} older backup(s) from Google Drive.");
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Database backup failed: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }
}