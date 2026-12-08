<?php

declare(strict_types=1);

namespace Reskyu\GdriveBackup;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleDriveClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';
    private const CHUNK_SIZE = 2097152; // 2 MB chunks (must be multiple of 256 KB)

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
    ) {}

    public function getAccessToken(): string
    {
        if ($this->clientId === '' || $this->clientSecret === '' || $this->refreshToken === '') {
            throw new RuntimeException('Google Drive OAuth credentials are missing. Check your .env configuration.');
        }

        $response = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $this->refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException('Failed to refresh Google Drive access token: ' . $response->body());
        }

        return $response->json('access_token');
    }

    /**
     * @return array{id: string, name: string}
     */
    public function verifyFolder(string $folderId): array
    {
        $token = $this->getAccessToken();

        $response = Http::withToken($token)->get(self::FILES_URL . '/' . urlencode($folderId), [
            'fields' => 'id,name,mimeType,trashed',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to access target Google Drive folder: ' . $response->body());
        }

        $data = $response->json();

        if (($data['trashed'] ?? false) === true) {
            throw new RuntimeException('The configured Google Drive folder is in the trash.');
        }

        if (($data['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
            throw new RuntimeException('The configured GOOGLE_DRIVE_BACKUP_FOLDER_ID is not a folder.');
        }

        return [
            'id' => (string) $data['id'],
            'name' => (string) $data['name'],
        ];
    }

    /**
     * Uploads a local file to a Google Drive folder using a resumable chunked session.
     *
     * @return array{id: string, name: string}
     */
    public function uploadFile(string $localPath, string $remoteFileName, string $folderId): array
    {
        if (! is_file($localPath)) {
            throw new RuntimeException("Backup file not found at: {$localPath}");
        }

        $token = $this->getAccessToken();
        $fileSize = (int) filesize($localPath);

        $initResponse = Http::withToken($token)
            ->withHeaders([
                'X-Upload-Content-Type' => 'application/gzip',
                'X-Upload-Content-Length' => (string) $fileSize,
            ])
            ->post(self::UPLOAD_URL . '?uploadType=resumable', [
                'name' => $remoteFileName,
                'parents' => [$folderId],
            ]);

        $uploadUri = $initResponse->header('Location');

        if (! $initResponse->successful() || $uploadUri === '') {
            throw new RuntimeException('Failed to initiate Google Drive upload session: ' . $initResponse->body());
        }

        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open backup file for reading: {$localPath}");
        }

        try {
            $offset = 0;
            $uploadedData = null;

            while (! feof($handle)) {
                $chunk = fread($handle, self::CHUNK_SIZE);
                if ($chunk === false || $chunk === '') {
                    break;
                }

                $chunkLength = strlen($chunk);
                $rangeEnd = $offset + $chunkLength - 1;

                $chunkResponse = Http::withHeaders([
                    'Content-Length' => (string) $chunkLength,
                    'Content-Range' => "bytes {$offset}-{$rangeEnd}/{$fileSize}",
                ])->withBody($chunk, 'application/gzip')->put($uploadUri);

                if ($chunkResponse->status() === 308) {
                    $offset += $chunkLength;

                    continue;
                }

                if ($chunkResponse->successful()) {
                    $uploadedData = $chunkResponse->json();
                    break;
                }

                throw new RuntimeException('Chunk upload failed: ' . $chunkResponse->body());
            }

            if (! is_array($uploadedData) || ! isset($uploadedData['id'])) {
                throw new RuntimeException('Google Drive upload finished without returning file metadata.');
            }

            return [
                'id' => (string) $uploadedData['id'],
                'name' => (string) ($uploadedData['name'] ?? $remoteFileName),
            ];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Deletes backups older than the newest $keepLatest files matching $prefix.
     */
    public function pruneOldBackups(string $folderId, string $prefix, int $keepLatest): int
    {
        if ($keepLatest < 1) {
            return 0;
        }

        $token = $this->getAccessToken();
        $escapedPrefix = str_replace("'", "\\'", $prefix);

        $response = Http::withToken($token)->get(self::FILES_URL, [
            'q' => "'{$folderId}' in parents and name contains '{$escapedPrefix}' and trashed = false",
            'orderBy' => 'createdTime desc',
            'pageSize' => 100,
            'fields' => 'files(id,name,createdTime)',
        ]);

        if (! $response->successful()) {
            return 0;
        }

        $files = $response->json('files', []);
        $toDelete = array_slice($files, $keepLatest);
        $deletedCount = 0;

        foreach ($toDelete as $file) {
            if (! isset($file['id'])) {
                continue;
            }

            $deleteResponse = Http::withToken($token)->delete(self::FILES_URL . '/' . urlencode((string) $file['id']));
            if ($deleteResponse->successful()) {
                $deletedCount++;
            }
        }

        return $deletedCount;
    }
}