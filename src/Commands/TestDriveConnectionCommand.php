<?php

declare(strict_types=1);

namespace Reskyu\GdriveBackup\Commands;

use Illuminate\Console\Command;
use Reskyu\GdriveBackup\GoogleDriveClient;
use Throwable;

class TestDriveConnectionCommand extends Command
{
    protected $signature = 'db:backup-drive:test';

    protected $description = 'Verify Google Drive OAuth credentials and target backup folder access';

    public function handle(GoogleDriveClient $drive): int
    {
        $folderId = (string) config('gdrive-backup.folder_id', '');

        if ($folderId === '') {
            $this->error('GOOGLE_DRIVE_BACKUP_FOLDER_ID is not set.');

            return self::FAILURE;
        }

        try {
            $this->line('Authenticating with Google OAuth 2.0...');
            $folder = $drive->verifyFolder($folderId);

            $this->info("Connected! Target folder: \"{$folder['name']}\" (ID: {$folder['id']})");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Connection check failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}