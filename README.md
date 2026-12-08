# Laravel Google Drive DB Backup

Automated, lightweight MySQL and MariaDB database backups streamed directly to a Google Drive folder—with built-in scheduling and automatic retention cleanup.

Unlike heavy backup suites that rely on `mysqldump` system binaries, `exec()`, or the massive `google/apiclient` SDK, this package streams compressed `.sql.gz` dumps using pure PHP (`PDO` + `zlib`) and uploads them via Google Drive REST API v3 chunked resumable sessions. It runs identically on Linux VPS servers, shared hosting, and Windows/XAMPP environments.

## Features

- **No `mysqldump` or `exec()` Required:** Streams schema and batched `INSERT` statements directly through PDO into a compressed `.sql.gz` archive.
- **Zero `google/apiclient` Bloat:** Communicates directly with Google OAuth 2.0 and Drive API v3 using Laravel's native `Http` client.
- **Resumable 2 MB Chunked Uploads:** Safely uploads large database archives without hitting PHP memory or request payload limits.
- **Built-In Auto-Scheduling:** Automatically registers with Laravel's task scheduler (`hourly`, `twiceDaily`, `daily`, or `weekly`) right from your `.env` file.
- **Automatic Retention Cleanup:** Keeps only your latest *N* backups in the target Google Drive folder and deletes older archives automatically.
- **Connection Verification Command:** Includes `php artisan db:backup-drive:test` to verify OAuth credentials and folder permissions before running a backup.

## Requirements

- PHP `8.2` or higher (`ext-pdo` and `ext-zlib` enabled)
- Laravel `10.x`, `11.x`, `12.x`, or `13.x`
- MySQL or MariaDB database connection

## Installation

1. Install the package via Composer:

```bash
composer require reskyu/laravel-gdrive-db-backup
```

2. Publish the configuration file:

```bash
php artisan vendor:publish --tag=gdrive-backup-config
```

This creates `config/gdrive-backup.php` in your application.

---

## Setting Up Google Drive OAuth 2.0 Credentials

To allow your server to upload backups to your Google Drive folder without interactive logins, generate a **Client ID**, **Client Secret**, and **Refresh Token**:

### Step 1: Create OAuth Credentials in Google Cloud Console
1. Open the [Google Cloud Console](https://console.cloud.google.com/) and create or select a project.
2. Go to **APIs & Services > Library**, search for **Google Drive API**, and click **Enable**.
3. Go to **APIs & Services > OAuth consent screen**, configure your app details (External or Internal), and add your Google account under **Test users** if the app is in testing mode.
4. Go to **APIs & Services > Credentials > Create Credentials > OAuth client ID**.
5. Choose **Web application**, add `https://developers.google.com/oauthplayground` under **Authorized redirect URIs**, and click **Create**.
6. Copy your **Client ID** and **Client Secret**.

### Step 2: Generate a Refresh Token via OAuth 2.0 Playground
1. Open the [Google OAuth 2.0 Playground](https://developers.google.com/oauthplayground/).
2. Click the gear icon (**OAuth 2.0 configuration**) in the top-right corner, check **Use your own OAuth credentials**, and paste your **Client ID** and **Client Secret**.
3. In **Step 1 (Select & authorize APIs)** on the left, enter the scope:
   ```text
   [https://www.googleapis.com/auth/drive](https://www.googleapis.com/auth/drive)
   ```
   Click **Authorize APIs** and sign in with the Google account that owns your backup folder.
4. In **Step 2 (Exchange authorization code for tokens)**, click **Exchange authorization code for tokens**.
5. Copy the generated **Refresh token**.

*(Tip: Publishing your OAuth consent screen status to **In production** in Google Cloud Console prevents refresh tokens from expiring after 7 days.)*

### Step 3: Get Your Google Drive Folder ID
1. Create a folder in Google Drive (e.g., `Laravel Backups`).
2. Open the folder and copy the ID from the browser URL:
   ```text
   [https://drive.google.com/drive/folders/1a2B3c4D5e6F7g8H9i0J](https://drive.google.com/drive/folders/1a2B3c4D5e6F7g8H9i0J)
                                          └─────────┬────────┘
                                                Folder ID
   ```

---

## Configuration

Add your credentials and preferences to your `.env` file:

```env
GOOGLE_DRIVE_CLIENT_ID=your-client-id.apps.googleusercontent.com
GOOGLE_DRIVE_CLIENT_SECRET=your-client-secret
GOOGLE_DRIVE_REFRESH_TOKEN=your-refresh-token
GOOGLE_DRIVE_BACKUP_FOLDER_ID=your-target-folder-id

# Optional settings (shown with defaults)
GDRIVE_BACKUP_DB_CONNECTION=mysql
GDRIVE_BACKUP_PREFIX=db-backup
GDRIVE_BACKUP_KEEP_LATEST=7
GDRIVE_BACKUP_SCHEDULE_ENABLED=true
GDRIVE_BACKUP_FREQUENCY=daily
GDRIVE_BACKUP_AT=02:00
```

### Configuration Options

| Environment Key | Config Key | Description | Default |
| :--- | :--- | :--- | :--- |
| `GOOGLE_DRIVE_CLIENT_ID` | `client_id` | Google Cloud OAuth 2.0 Client ID | `null` |
| `GOOGLE_DRIVE_CLIENT_SECRET` | `client_secret` | Google Cloud OAuth 2.0 Client Secret | `null` |
| `GOOGLE_DRIVE_REFRESH_TOKEN` | `refresh_token` | Long-lived OAuth 2.0 Refresh Token | `null` |
| `GOOGLE_DRIVE_BACKUP_FOLDER_ID` | `folder_id` | Target Google Drive folder ID | `null` |
| `GDRIVE_BACKUP_DB_CONNECTION` | `connection` | Laravel database connection name to dump | `DB_CONNECTION` |
| `GDRIVE_BACKUP_PREFIX` | `filename_prefix` | Filename prefix used for naming and retention matching | `db-backup` |
| `GDRIVE_BACKUP_KEEP_LATEST` | `keep_latest` | Number of recent backups to retain in Google Drive | `7` |
| `GDRIVE_BACKUP_SCHEDULE_ENABLED` | `schedule.enabled` | Enable or disable automatic Laravel scheduler registration | `true` |
| `GDRIVE_BACKUP_FREQUENCY` | `schedule.frequency` | Schedule interval: `hourly`, `twiceDaily`, `daily`, or `weekly` | `daily` |
| `GDRIVE_BACKUP_AT` | `schedule.at` | Time of day (`HH:MM`) for `daily` and `weekly` schedules | `02:00` |

---

## Usage

### 1. Verify Google Drive Connection
Confirm your OAuth credentials can refresh an access token and locate your target folder:

```bash
php artisan db:backup-drive:test
```

### 2. Run a Backup Manually
Dump the database, upload the compressed `.sql.gz` file to Google Drive, and prune old backups:

```bash
php artisan db:backup-drive
```

#### Command Options

Override the database connection or retention count on the fly:

```bash
php artisan db:backup-drive --connection=tenant_db --keep=14
```

### 3. Automatic Scheduled Backups
When `GDRIVE_BACKUP_SCHEDULE_ENABLED=true`, the package automatically registers `db:backup-drive` with `withoutOverlapping()` in Laravel's scheduler. Verify that it is registered:

```bash
php artisan schedule:list
```

Make sure your server's cron is running Laravel's scheduler every minute:

```cron
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

---

## Restoring a Backup

1. Download the `.sql.gz` archive from your Google Drive folder.
2. Extract and import it into MySQL/MariaDB:

```bash
gunzip < db-backup-mysql-2026-12-08_02-00-00.sql.gz | mysql -u your_user -p your_database
```

## Contributing

Contributions and pull requests are welcome. Feel free to open an issue on GitHub if you encounter edge cases or want to suggest additional database drivers.

## License

The MIT License (MIT). Please see [LICENSE.md](LICENSE.md) for details.