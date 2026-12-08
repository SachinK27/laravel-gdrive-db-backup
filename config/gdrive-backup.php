<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Google Drive OAuth 2.0 Credentials
    |--------------------------------------------------------------------------
    */
    'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
    'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Target Google Drive Folder ID
    |--------------------------------------------------------------------------
    | Found in the Drive folder URL: https://drive.google.com/drive/folders/{ID}
    */
    'folder_id' => env('GOOGLE_DRIVE_BACKUP_FOLDER_ID'),

    /*
    |--------------------------------------------------------------------------
    | Database & Backup Naming
    |--------------------------------------------------------------------------
    */
    'connection' => env('GDRIVE_BACKUP_DB_CONNECTION', env('DB_CONNECTION', 'mysql')),
    'filename_prefix' => env('GDRIVE_BACKUP_PREFIX', 'db-backup'),

    /*
    |--------------------------------------------------------------------------
    | Retention Policy
    |--------------------------------------------------------------------------
    | Number of most recent backups to keep in the target Drive folder.
    | Older backups matching the filename prefix will be deleted automatically.
    */
    'keep_latest' => (int) env('GDRIVE_BACKUP_KEEP_LATEST', 7),

    /*
    |--------------------------------------------------------------------------
    | Automatic Schedule
    |--------------------------------------------------------------------------
    | Supported frequencies: 'hourly', 'twiceDaily', 'daily', 'weekly'
    */
    'schedule' => [
        'enabled' => (bool) env('GDRIVE_BACKUP_SCHEDULE_ENABLED', true),
        'frequency' => env('GDRIVE_BACKUP_FREQUENCY', 'daily'),
        'at' => env('GDRIVE_BACKUP_AT', '02:00'),
    ],
];