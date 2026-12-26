<?php

namespace App\Services;

use App\Models\Folder;
use App\Models\StoredFile;
use App\Models\User;
use Google\Client;
use Google\Service\Drive;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;

class GoogleDriveStorageService
{
    public const QUOTA_CACHE_KEY = 'google_drive_quota_info';

    /**
     * Read stored Google OAuth token JSON if present.
     *
     * @return array<string, mixed>|null
     */
    public function readStoredGoogleToken(): ?array
    {
        $tokenFile = storage_path('app/google_drive_token.json');
        if (! file_exists($tokenFile)) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($tokenFile), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Resolve active Google OAuth refresh token, prioritizing live token JSON over .env.
     */
    public function resolveGoogleRefreshToken(): ?string
    {
        $tokenData = $this->readStoredGoogleToken();
        if (! empty($tokenData['refresh_token'])) {
            return (string) $tokenData['refresh_token'];
        }

        $envToken = config('filesystems.disks.google.refreshToken');

        return ! empty($envToken) ? (string) $envToken : null;
    }

    /**
     * Determine whether Google Drive credentials/tokens are connected.
     */
    public function isConnected(): bool
    {
        if (! empty($this->resolveGoogleRefreshToken())) {
            return true;
        }

        $serviceAccount = config('filesystems.disks.google.serviceAccountKey');
        $teamDriveId = config('filesystems.disks.google.teamDriveId');

        return ! empty($serviceAccount) && file_exists($serviceAccount) && ! empty($teamDriveId);
    }

    /**
     * Resolve target storage disk: strictly 'google' when connected, 'local' otherwise.
     */
    public function resolveTargetDisk(): string
    {
        if ($this->isConnected()) {
            return 'google';
        }

        $defaultDisk = (string) config('filesystems.default', 'local');

        return $defaultDisk === 'google' ? 'local' : $defaultDisk;
    }

    /**
     * Build a readable, collision-free relative storage path for a user's file.
     */
    public function buildFilePath(int $userId, string $originalName): string
    {
        $rawExt = pathinfo($originalName, PATHINFO_EXTENSION);
        $safeExt = preg_replace('/[^a-z0-9]+/', '', strtolower($rawExt));
        $safeExt = $safeExt !== '' ? substr($safeExt, 0, 12) : 'bin';

        $baseName = pathinfo($originalName, PATHINFO_FILENAME);
        $slug = Str::slug($baseName);
        if ($slug === '') {
            $slug = 'berkas';
        }
        $slug = Str::limit($slug, 60, '');
        $suffix = strtolower(Str::random(6));

        return "drive/{$userId}/{$slug}_{$suffix}.{$safeExt}";
    }

    /**
     * Stream a file directly from a temporary source path to the target storage disk.
     * When $disk is 'google', zero copies are written to Hostinger local storage.
     */
    public function storeFromPath(string $sourcePath, string $relativePath, string $disk): void
    {
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new \RuntimeException('Berkas sumber sementara tidak ditemukan atau tidak dapat dibaca.');
        }

        $stream = fopen($sourcePath, 'rb');
        if (! is_resource($stream)) {
            throw new \RuntimeException('Gagal membuka stream berkas untuk diunggah.');
        }

        try {
            $written = Storage::disk($disk)->put($relativePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false || ! Storage::disk($disk)->exists($relativePath)) {
            throw new \RuntimeException("Berkas gagal diverifikasi pada penyimpanan [{$disk}].");
        }

        if ($disk === 'google') {
            Cache::forget(self::QUOTA_CACHE_KEY);
        }
    }

    /**
     * Generate a compact WebP thumbnail in memory and store it ONLY on $targetDisk.
     * Never writes to local Hostinger storage when $targetDisk is 'google'.
     */
    public function generateWebpThumbnail(string $sourcePath, int $userId, string $targetDisk): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            return null;
        }

        if (! file_exists($sourcePath)) {
            return null;
        }

        $imageInfo = @getimagesize($sourcePath);
        if (! $imageInfo) {
            return null;
        }

        [$origWidth, $origHeight, $imageType] = $imageInfo;
        if ($origWidth <= 0 || $origHeight <= 0) {
            return null;
        }

        $srcImage = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            IMAGETYPE_GIF => @imagecreatefromgif($sourcePath),
            default => null,
        };

        if (! $srcImage) {
            return null;
        }

        $maxDimension = 320;
        $scalingFactor = min($maxDimension / $origWidth, $maxDimension / $origHeight, 1.0);
        $newWidth = max(1, (int) round($origWidth * $scalingFactor));
        $newHeight = max(1, (int) round($origHeight * $scalingFactor));

        $thumbImage = imagecreatetruecolor($newWidth, $newHeight);
        if (! $thumbImage) {
            imagedestroy($srcImage);

            return null;
        }

        imagealphablending($thumbImage, false);
        imagesavealpha($thumbImage, true);
        $transparent = imagecolorallocatealpha($thumbImage, 255, 255, 255, 127);
        imagefilledrectangle($thumbImage, 0, 0, $newWidth, $newHeight, $transparent);
        imagealphablending($thumbImage, true);

        imagecopyresampled(
            $thumbImage,
            $srcImage,
            0, 0, 0, 0,
            $newWidth,
            $newHeight,
            $origWidth,
            $origHeight
        );

        $thumbFilename = 'thumb_'.Str::uuid().'.webp';
        $thumbRelativePath = "drive/{$userId}/thumbs/{$thumbFilename}";

        ob_start();
        imagewebp($thumbImage, null, 82);
        $thumbData = ob_get_clean();

        imagedestroy($srcImage);
        imagedestroy($thumbImage);

        if (! $thumbData) {
            return null;
        }

        try {
            $written = Storage::disk($targetDisk)->put($thumbRelativePath, $thumbData);
            if ($written !== false) {
                return $thumbRelativePath;
            }
        } catch (\Throwable $e) {
            Log::warning("Thumbnail upload to [{$targetDisk}] failed: ".$e->getMessage());
        }

        return null;
    }

    /**
     * Delete physical file and thumbnail across both Google Drive (if connected) and local storage.
     */
    public function deleteStoredFileMedia(StoredFile $file): void
    {
        $paths = array_values(array_filter([$file->file_path, $file->thumbnail_path]));

        if ($this->isConnected()) {
            foreach ($paths as $path) {
                try {
                    if (Storage::disk('google')->exists($path)) {
                        Storage::disk('google')->delete($path);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Gagal menghapus berkas dari Google Drive: '.$e->getMessage(), [
                        'file_id' => $file->id,
                        'path' => $path,
                    ]);
                }
            }
            Cache::forget(self::QUOTA_CACHE_KEY);
        }

        foreach ($paths as $path) {
            try {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal menghapus berkas dari penyimpanan lokal: '.$e->getMessage(), [
                    'file_id' => $file->id,
                    'path' => $path,
                ]);
            }
        }
    }

    /**
     * Get the base directory for temporary chunk assembly in the OS temp folder (outside storage/app/private).
     */
    public function getChunkStagingBaseDir(): string
    {
        $sysTemp = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'swanflow_chunks';
        if (! is_dir($sysTemp)) {
            @mkdir($sysTemp, 0755, true);
        }
        if (is_dir($sysTemp) && is_writable($sysTemp)) {
            return $sysTemp;
        }

        $fallback = storage_path('framework/cache/swanflow_chunks');
        if (! is_dir($fallback)) {
            @mkdir($fallback, 0755, true);
        }

        return $fallback;
    }

    /**
     * Resolve and create an isolated staging directory for one chunked upload.
     */
    public function getChunkStagingDirectory(string $scopeKey, string $fileUuid): string
    {
        $safeScope = preg_replace('/[^a-zA-Z0-9_-]/', '', $scopeKey) ?: 'default';
        $safeUuid = preg_replace('/[^a-zA-Z0-9_-]/', '', $fileUuid) ?: Str::random(16);

        $dir = $this->getChunkStagingBaseDir()
            .DIRECTORY_SEPARATOR.$safeScope
            .DIRECTORY_SEPARATOR.$safeUuid;

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Recursively remove a temporary staging directory and its contents.
     */
    public function removeDirectoryRecursively(string $dirPath): void
    {
        if (! is_dir($dirPath)) {
            return;
        }

        $items = @scandir($dirPath);
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $fullPath = $dirPath.DIRECTORY_SEPARATOR.$item;
            if (is_dir($fullPath)) {
                $this->removeDirectoryRecursively($fullPath);
            } else {
                @unlink($fullPath);
            }
        }

        @rmdir($dirPath);
    }

    /**
     * Prune abandoned chunk staging folders in both OS temp dir and legacy local storage.
     *
     * @return array{files: int, bytes: int}
     */
    public function pruneStaleChunkDirectories(int $olderThanSeconds = 7200, bool $purgeAllLegacyLocalChunks = false): array
    {
        $removedFiles = 0;
        $removedBytes = 0;
        $cutoff = time() - max(0, $olderThanSeconds);

        // 1. Clean OS temp staging directories
        $baseDir = $this->getChunkStagingBaseDir();
        if (is_dir($baseDir)) {
            foreach (@scandir($baseDir) ?: [] as $scope) {
                if ($scope === '.' || $scope === '..') {
                    continue;
                }
                $scopePath = $baseDir.DIRECTORY_SEPARATOR.$scope;
                if (! is_dir($scopePath)) {
                    continue;
                }
                foreach (@scandir($scopePath) ?: [] as $uuidDir) {
                    if ($uuidDir === '.' || $uuidDir === '..') {
                        continue;
                    }
                    $target = $scopePath.DIRECTORY_SEPARATOR.$uuidDir;
                    if (is_dir($target) && ($olderThanSeconds === 0 || (int) @filemtime($target) <= $cutoff)) {
                        $stats = $this->measureDirectory($target);
                        $removedFiles += $stats['files'];
                        $removedBytes += $stats['bytes'];
                        $this->removeDirectoryRecursively($target);
                    }
                }
            }
        }

        // 2. Clean legacy storage/app/private/temp_chunks directories
        try {
            $localTempFiles = Storage::disk('local')->allFiles('temp_chunks');
            foreach ($localTempFiles as $tempFile) {
                $lastMod = 0;
                try {
                    $lastMod = Storage::disk('local')->lastModified($tempFile);
                } catch (\Throwable) {
                }

                if ($purgeAllLegacyLocalChunks || $olderThanSeconds === 0 || $lastMod <= $cutoff) {
                    try {
                        $removedBytes += (int) Storage::disk('local')->size($tempFile);
                    } catch (\Throwable) {
                    }
                    Storage::disk('local')->delete($tempFile);
                    $removedFiles++;
                }
            }

            // Remove any now-empty subdirectories inside temp_chunks
            $dirs = array_reverse(Storage::disk('local')->allDirectories('temp_chunks'));
            foreach ($dirs as $dir) {
                if (empty(Storage::disk('local')->allFiles($dir))) {
                    Storage::disk('local')->deleteDirectory($dir);
                }
            }
            if (Storage::disk('local')->exists('temp_chunks') && empty(Storage::disk('local')->allFiles('temp_chunks'))) {
                Storage::disk('local')->deleteDirectory('temp_chunks');
            }
        } catch (\Throwable $e) {
            Log::warning('Could not prune legacy local temp_chunks: '.$e->getMessage());
        }

        return [
            'files' => $removedFiles,
            'bytes' => $removedBytes,
        ];
    }

    /**
     * Inspect local Hostinger private storage footprint for diagnostics.
     *
     * @return array{
     *     drive_files_count: int,
     *     drive_thumbs_count: int,
     *     temp_chunks_count: int,
     *     total_files_count: int,
     *     total_bytes: int,
     *     total_mb: float,
     * }
     */
    public function auditLocalDriveStorage(?int $userId = null): array
    {
        $drivePrefix = $userId ? "drive/{$userId}" : 'drive';
        $driveFilesCount = 0;
        $driveThumbsCount = 0;
        $tempChunksCount = 0;
        $totalBytes = 0;

        try {
            if (Storage::disk('local')->exists($drivePrefix)) {
                foreach (Storage::disk('local')->allFiles($drivePrefix) as $path) {
                    if (preg_match('#(^|/)thumbs/#i', $path)) {
                        $driveThumbsCount++;
                    } else {
                        $driveFilesCount++;
                    }
                    try {
                        $totalBytes += (int) Storage::disk('local')->size($path);
                    } catch (\Throwable) {
                    }
                }
            }

            if (Storage::disk('local')->exists('temp_chunks')) {
                foreach (Storage::disk('local')->allFiles('temp_chunks') as $path) {
                    $tempChunksCount++;
                    try {
                        $totalBytes += (int) Storage::disk('local')->size($path);
                    } catch (\Throwable) {
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('auditLocalDriveStorage error: '.$e->getMessage());
        }

        return [
            'drive_files_count' => $driveFilesCount,
            'drive_thumbs_count' => $driveThumbsCount,
            'temp_chunks_count' => $tempChunksCount,
            'total_files_count' => $driveFilesCount + $driveThumbsCount + $tempChunksCount,
            'total_bytes' => $totalBytes,
            'total_mb' => round($totalBytes / (1024 * 1024), 2),
        ];
    }

    /**
     * Build an authenticated Google API Client instance.
     */
    public function getGoogleClient(): ?Client
    {
        $clientId = config('filesystems.disks.google.clientId');
        $clientSecret = config('filesystems.disks.google.clientSecret');
        $tokenData = $this->readStoredGoogleToken();
        $refreshToken = $this->resolveGoogleRefreshToken();

        if (empty($refreshToken) && (empty(config('filesystems.disks.google.serviceAccountKey')) || ! file_exists(config('filesystems.disks.google.serviceAccountKey')))) {
            return null;
        }

        $client = new Client;
        if (! empty($refreshToken)) {
            $client->setClientId((string) $clientId);
            $client->setClientSecret((string) $clientSecret);

            if (is_array($tokenData) && ! empty($tokenData['access_token'])) {
                $client->setAccessToken($tokenData);
            }

            if (empty($client->getAccessToken()) || $client->isAccessTokenExpired()) {
                $refreshed = $client->fetchAccessTokenWithRefreshToken($refreshToken);
                if (is_array($refreshed) && isset($refreshed['error'])) {
                    $errDetail = $refreshed['error_description'] ?? $refreshed['error'];
                    throw new \RuntimeException('Google OAuth token refresh gagal: '.$errDetail);
                }
                if (is_array($refreshed) && ! empty($refreshed['access_token'])) {
                    $merged = array_merge($tokenData ?? [], $refreshed, ['refresh_token' => $refreshToken]);
                    @file_put_contents(storage_path('app/google_drive_token.json'), json_encode($merged, JSON_PRETTY_PRINT));
                }
            }
        } elseif (! empty(config('filesystems.disks.google.serviceAccountKey')) && file_exists(config('filesystems.disks.google.serviceAccountKey'))) {
            $client->setAuthConfig(config('filesystems.disks.google.serviceAccountKey'));
            $client->addScope(Drive::DRIVE);
        }

        return $client;
    }

    /**
     * Fetch live Google Drive quota metadata (cached 5 minutes on success, never caches failures).
     *
     * @return array{
     *     connected: bool,
     *     limit_bytes: int,
     *     usage_bytes: int,
     *     usage_in_drive_bytes: int,
     *     email: ?string,
     *     display_name: ?string,
     * }|null
     */
    public function getQuotaInfo(?string &$lastError = null): ?array
    {
        if (! $this->isConnected()) {
            $lastError = 'Token Google Drive belum tersimpan.';

            return null;
        }

        $cached = Cache::get(self::QUOTA_CACHE_KEY);
        if (is_array($cached) && ! empty($cached['connected'])) {
            return $cached;
        }

        try {
            $client = $this->getGoogleClient();
            if (! $client) {
                $lastError = 'Konfigurasi Google Drive client belum lengkap.';

                return null;
            }

            $service = new Drive($client);
            $about = $service->about->get(['fields' => 'storageQuota,user']);
            $storageQuota = $about->getStorageQuota();
            $gUser = $about->getUser();

            $limitBytes = (int) $storageQuota->getLimit();
            $usageBytes = (int) $storageQuota->getUsage();
            $usageInDrive = (int) $storageQuota->getUsageInDrive();

            if ($limitBytes <= 0) {
                $limitBytes = 5 * 1024 * 1024 * 1024 * 1024; // 5 TB fallback for Workspace pooled storage
            }

            $info = [
                'connected' => true,
                'limit_bytes' => $limitBytes,
                'usage_bytes' => $usageBytes,
                'usage_in_drive_bytes' => $usageInDrive,
                'email' => $gUser ? $gUser->getEmailAddress() : null,
                'display_name' => $gUser ? $gUser->getDisplayName() : null,
            ];

            Cache::put(self::QUOTA_CACHE_KEY, $info, 300);

            return $info;
        } catch (\Throwable $e) {
            $lastError = $e->getMessage();
            Log::error('Google Drive Quota fetch error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Perform complete two-way synchronization between SwanDrive DB, Google Drive, and Hostinger local storage:
     * 1. Push any remaining DB-tracked local files & thumbnails to Google Drive and remove local copies.
     * 2. Scan Google Drive folder contents and reconcile metadata, import new cloud files, and prune deleted ghosts.
     * 3. Purge orphaned Hostinger local files, thumbnails, and stale temp chunks.
     *
     * @return array{
     *     pushed_files: int,
     *     pushed_thumbs: int,
     *     imported_files: int,
     *     updated_files: int,
     *     pruned_files: int,
     *     cleaned_local_files: int,
     *     cleaned_local_bytes: int,
     *     errors: array<int, string>,
     * }
     */
    public function syncUserFiles(User $user): array
    {
        if (! $this->isConnected()) {
            throw new \RuntimeException('Google Drive belum terhubung.');
        }

        $result = [
            'pushed_files' => 0,
            'pushed_thumbs' => 0,
            'imported_files' => 0,
            'updated_files' => 0,
            'pruned_files' => 0,
            'cleaned_local_files' => 0,
            'cleaned_local_bytes' => 0,
            'errors' => [],
        ];

        $existingFiles = $user->storedFiles()->get();

        // Phase 1: Push any DB-tracked local files and thumbnails to Google Drive
        foreach ($existingFiles as $storedFile) {
            if (Storage::disk('local')->exists($storedFile->file_path)) {
                try {
                    $localStream = Storage::disk('local')->readStream($storedFile->file_path);
                    if (is_resource($localStream)) {
                        try {
                            Storage::disk('google')->put($storedFile->file_path, $localStream);
                        } finally {
                            if (is_resource($localStream)) {
                                fclose($localStream);
                            }
                        }

                        if (Storage::disk('google')->exists($storedFile->file_path)) {
                            Storage::disk('local')->delete($storedFile->file_path);
                            $result['pushed_files']++;
                        } else {
                            $result['errors'][] = "Berkas #{$storedFile->id} gagal diverifikasi di Google Drive.";
                        }
                    }
                } catch (\Throwable $e) {
                    $result['errors'][] = "Gagal unggah berkas #{$storedFile->id}: ".$e->getMessage();
                    Log::error("syncUserFiles failed pushing file #{$storedFile->id}: ".$e->getMessage());
                }
            }

            if ($storedFile->thumbnail_path && Storage::disk('local')->exists($storedFile->thumbnail_path)) {
                try {
                    if (! Storage::disk('google')->exists($storedFile->thumbnail_path)) {
                        $thumbStream = Storage::disk('local')->readStream($storedFile->thumbnail_path);
                        if (is_resource($thumbStream)) {
                            try {
                                Storage::disk('google')->put($storedFile->thumbnail_path, $thumbStream);
                            } finally {
                                if (is_resource($thumbStream)) {
                                    fclose($thumbStream);
                                }
                            }
                        }
                    }

                    if (Storage::disk('google')->exists($storedFile->thumbnail_path)) {
                        Storage::disk('local')->delete($storedFile->thumbnail_path);
                        $result['pushed_thumbs']++;
                    }
                } catch (\Throwable $e) {
                    Log::warning("syncUserFiles failed pushing thumbnail #{$storedFile->id}: ".$e->getMessage());
                }
            }
        }

        // Phase 2: Scan Google Drive root recursively
        $remoteFiles = [];
        $remoteThumbPaths = [];

        $listing = Storage::disk('google')->listContents('', true);
        foreach ($listing as $item) {
            if (! $item->isFile()) {
                continue;
            }

            $path = ltrim(str_replace('\\', '/', $item->path()), '/');
            if ($path === '') {
                continue;
            }

            $basename = basename($path);
            if (str_starts_with($basename, '.') || str_starts_with($basename, '_swanflow_ping_')) {
                continue;
            }

            if (preg_match('#(^|/)thumbs/#i', $path)) {
                $remoteThumbPaths[$path] = true;

                continue;
            }

            // Preserve per-user isolation if another user's drive/{other_id}/ folder exists
            if (preg_match('#^drive/(\d+)/#', $path, $matches) && (int) $matches[1] !== $user->id) {
                continue;
            }

            $mime = $item instanceof FileAttributes ? $item->mimeType() : null;
            if ($mime && str_starts_with($mime, 'application/vnd.google-apps.')) {
                continue;
            }

            $size = $item instanceof FileAttributes ? $item->fileSize() : null;
            if ($size === null) {
                try {
                    $size = Storage::disk('google')->size($path);
                } catch (\Throwable) {
                    $size = 0;
                }
            }

            $remoteFiles[$path] = [
                'path' => $path,
                'size' => (int) $size,
                'mime' => $mime,
            ];
        }

        // Phase 3: Reconcile existing DB records (update metadata & prune files deleted on Google Drive)
        $trackedPaths = [];

        foreach ($existingFiles as $storedFile) {
            $normPath = ltrim(str_replace('\\', '/', $storedFile->file_path), '/');

            if (isset($remoteFiles[$normPath])) {
                $trackedPaths[$normPath] = true;
                $remoteInfo = $remoteFiles[$normPath];
                $updates = [];

                if ($remoteInfo['size'] > 0 && (int) $storedFile->size_bytes !== $remoteInfo['size']) {
                    $updates['size_bytes'] = $remoteInfo['size'];
                }

                if (! empty($remoteInfo['mime']) && (empty($storedFile->mime_type) || $storedFile->mime_type === 'application/octet-stream')) {
                    $updates['mime_type'] = $remoteInfo['mime'];
                }

                if ($storedFile->thumbnail_path) {
                    $normThumb = ltrim(str_replace('\\', '/', $storedFile->thumbnail_path), '/');
                    if (
                        ! isset($remoteThumbPaths[$normThumb])
                        && ! Storage::disk('local')->exists($storedFile->thumbnail_path)
                        && ! Storage::disk('google')->exists($storedFile->thumbnail_path)
                    ) {
                        $updates['thumbnail_path'] = null;
                    }
                }

                if (! empty($updates)) {
                    $storedFile->update($updates);
                    $result['updated_files']++;
                }

                continue;
            }

            // Missing from remote listing: confirm absent on BOTH local and google before pruning
            if (Storage::disk('local')->exists($storedFile->file_path)) {
                $trackedPaths[$normPath] = true;

                continue;
            }

            $existsOnGoogle = false;
            try {
                $existsOnGoogle = Storage::disk('google')->exists($storedFile->file_path);
            } catch (\Throwable $e) {
                Log::warning("Could not confirm deletion of file #{$storedFile->id} on Google Drive: ".$e->getMessage());
                $existsOnGoogle = true; // Safety: never prune on transient lookup error
            }

            if ($existsOnGoogle) {
                $trackedPaths[$normPath] = true;

                continue;
            }

            // Confirmed deleted directly in Google Drive: clean stale thumbnail and remove ghost DB row
            if ($storedFile->thumbnail_path) {
                try {
                    if (Storage::disk('google')->exists($storedFile->thumbnail_path)) {
                        Storage::disk('google')->delete($storedFile->thumbnail_path);
                    }
                } catch (\Throwable) {
                }
                try {
                    if (Storage::disk('local')->exists($storedFile->thumbnail_path)) {
                        Storage::disk('local')->delete($storedFile->thumbnail_path);
                    }
                } catch (\Throwable) {
                }
            }

            $storedFile->delete();
            $result['pruned_files']++;
        }

        // Phase 4: Import new files added directly into Google Drive's SwanFlow Drive folder
        foreach ($remoteFiles as $path => $remoteInfo) {
            if (isset($trackedPaths[$path])) {
                continue;
            }

            $originalName = basename($path);
            $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
            $title = pathinfo($originalName, PATHINFO_FILENAME) ?: $originalName;
            $mimeType = $remoteInfo['mime'] ?: $this->guessMimeTypeFromExtension($extension);
            $category = StoredFile::detectCategory($extension, $mimeType);
            $folder = $this->resolveOrCreateFolderFromRemotePath($user, $path);

            $user->storedFiles()->create([
                'folder_id' => $folder?->id,
                'title' => Str::limit($title, 150, ''),
                'original_name' => $originalName,
                'file_path' => $path,
                'thumbnail_path' => null,
                'mime_type' => $mimeType,
                'extension' => $extension,
                'size_bytes' => $remoteInfo['size'],
                'category' => $category,
                'share_token' => Str::random(40),
                'is_public' => false,
                'download_count' => 0,
                'notes' => 'Disinkronkan otomatis dari Google Drive',
            ]);

            $result['imported_files']++;
        }

        // Phase 5: Purge ALL leftover Hostinger local files/thumbnails/chunks for this user
        if (empty($result['errors'])) {
            $userLocalDir = "drive/{$user->id}";
            try {
                if (Storage::disk('local')->exists($userLocalDir)) {
                    foreach (Storage::disk('local')->allFiles($userLocalDir) as $leftoverPath) {
                        try {
                            $result['cleaned_local_bytes'] += (int) Storage::disk('local')->size($leftoverPath);
                        } catch (\Throwable) {
                        }
                        Storage::disk('local')->delete($leftoverPath);
                        $result['cleaned_local_files']++;
                    }
                    Storage::disk('local')->deleteDirectory($userLocalDir);
                }
            } catch (\Throwable $e) {
                Log::warning('Could not clean leftover local drive files: '.$e->getMessage());
            }

            // Purge all legacy local temp_chunks (no longer used by chunk uploads) + stale OS temp chunks
            $prunedChunks = $this->pruneStaleChunkDirectories(300, true);
            $result['cleaned_local_files'] += $prunedChunks['files'];
            $result['cleaned_local_bytes'] += $prunedChunks['bytes'];
        }

        if ($result['pushed_files'] > 0 || $result['imported_files'] > 0 || $result['pruned_files'] > 0) {
            Cache::forget(self::QUOTA_CACHE_KEY);
        }

        return $result;
    }

    /**
     * Format bytes into a clean Indonesian-localized human-readable string.
     */
    public function formatBytes(int $bytes, int $mbDecimals = 1): string
    {
        if ($bytes >= 1099511627776) {
            return number_format($bytes / 1099511627776, ($bytes % 1099511627776 === 0 ? 0 : 2), ',', '.').' TB';
        }
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, ($bytes % 1073741824 === 0 ? 0 : 1), ',', '.').' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, $mbDecimals, ',', '.').' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', '.').' KB';
        }

        return $bytes.' B';
    }

    /**
     * Map nested folder segments in a Google Drive path to SwanDrive Folder records.
     */
    protected function resolveOrCreateFolderFromRemotePath(User $user, string $remotePath): ?Folder
    {
        $normalized = ltrim(str_replace('\\', '/', $remotePath), '/');
        $userPrefix = "drive/{$user->id}/";

        if (str_starts_with($normalized, $userPrefix)) {
            $normalized = substr($normalized, strlen($userPrefix));
        }

        $dir = dirname($normalized);
        if ($dir === '.' || $dir === '' || $dir === '/') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $dir), fn (string $seg) => $seg !== '' && $seg !== '.'));
        if (empty($segments)) {
            return null;
        }

        $parentId = null;
        $currentFolder = null;

        foreach ($segments as $segment) {
            $folderName = Str::limit(trim($segment), 120, '');
            if ($folderName === '') {
                continue;
            }

            $currentFolder = $user->folders()
                ->where('parent_id', $parentId)
                ->where('name', $folderName)
                ->first();

            if (! $currentFolder) {
                $currentFolder = $user->folders()->create([
                    'parent_id' => $parentId,
                    'name' => $folderName,
                    'color' => 'teal',
                    'share_token' => Str::random(40),
                    'is_public' => false,
                    'description' => 'Disinkronkan dari folder Google Drive',
                ]);
            }

            $parentId = $currentFolder->id;
        }

        return $currentFolder;
    }

    /**
     * Guess MIME type from extension when cloud metadata omits it.
     */
    protected function guessMimeTypeFromExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'zip' => 'application/zip',
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'mp3' => 'audio/mpeg',
            default => 'application/octet-stream',
        };
    }

    /**
     * Measure file count and byte total of a local filesystem directory.
     *
     * @return array{files: int, bytes: int}
     */
    protected function measureDirectory(string $dirPath): array
    {
        $files = 0;
        $bytes = 0;
        if (! is_dir($dirPath)) {
            return ['files' => 0, 'bytes' => 0];
        }

        foreach (@scandir($dirPath) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $fullPath = $dirPath.DIRECTORY_SEPARATOR.$item;
            if (is_dir($fullPath)) {
                $sub = $this->measureDirectory($fullPath);
                $files += $sub['files'];
                $bytes += $sub['bytes'];
            } elseif (is_file($fullPath)) {
                $files++;
                $bytes += (int) @filesize($fullPath);
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }
}
