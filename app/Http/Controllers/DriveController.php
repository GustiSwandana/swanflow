<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\StoredFile;
use App\Services\GoogleDriveStorageService;
use Google\Client;
use Google\Service\Drive;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class DriveController extends Controller
{
    public function __construct(private GoogleDriveStorageService $driveStorage) {}

    /**
     * Display the user's SwanDrive dashboard, folders, and stored files.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $activeCategory = $request->query('category', 'all');
        $search = $request->query('search');
        $folderId = $request->query('folder_id');
        $fileId = $request->query('file_id');
        $targetFileId = $fileId ? (int) $fileId : null;

        $currentFolder = null;
        $breadcrumbs = collect();
        $targetFile = null;

        if ($fileId) {
            $targetFile = $user->storedFiles()->find($fileId);
            if ($targetFile) {
                if (! $folderId && $targetFile->folder_id) {
                    $folderId = $targetFile->folder_id;
                }
                if ($activeCategory !== 'all' && $targetFile->category !== $activeCategory && ! $request->has('category')) {
                    $activeCategory = 'all';
                }
            }
        }

        $activeSource = $request->query('source', 'all'); // 'all', 'my', 'received'

        if ($folderId) {
            $currentFolder = $user->folders()->with('parent')->findOrFail($folderId);
            $breadcrumbs = $currentFolder->breadcrumbs();
            $folderQuery = $currentFolder->children()->withCount('files')->latest();
            $query = $currentFolder->files();
        } else {
            // Root level folders
            $folderQuery = $user->folders()->whereNull('parent_id')->withCount('files')->latest();
            $query = $user->storedFiles();

            // In root level, if not searching and category is 'all', show root files (files without folder)
            // But if a specific root file is targeted, ensure it is included
            if (empty($search) && $activeCategory === 'all') {
                $query->whereNull('folder_id');
            }
        }

        // Filter by source (Ownership / Asal Berkas)
        if ($activeSource === 'my') {
            // User's own folders (not starting with 📥 and not drop folders)
            $folderQuery->where('name', 'not like', '📥%')
                ->whereDoesntHave('uploadLinks');
            // User's own files (not from upload link and no uploader name)
            $query->whereNull('upload_link_id')
                ->whereNull('uploader_name');
        } elseif ($activeSource === 'received') {
            // Received / external folders (drop folders or starting with 📥)
            $folderQuery->where(function ($q) {
                $q->where('name', 'like', '📥%')
                    ->orWhereHas('uploadLinks');
            });
            // External files (uploaded via link or has uploader name)
            $query->where(function ($q) {
                $q->whereNotNull('upload_link_id')
                    ->orWhereNotNull('uploader_name');
            });
        }

        $folders = $folderQuery->get();

        if ($activeCategory === 'received') {
            $query->where(function ($q) {
                $q->whereNotNull('upload_link_id')
                    ->orWhereNotNull('uploader_name');
            });
        } elseif ($activeCategory === 'shared') {
            $query->where('is_public', true);
        } elseif ($activeCategory !== 'all' && in_array($activeCategory, ['document', 'image', 'archive', 'other'])) {
            $query->where('category', $activeCategory);
        }

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('original_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('uploader_name', 'like', "%{$search}%");
            });
        }

        $files = $query->with(['folder', 'uploadLink'])->latest()->get();

        $allFiles = $user->storedFiles()->get(['category', 'size_bytes', 'upload_link_id', 'uploader_name', 'is_public']);
        $totalBytes = $allFiles->sum('size_bytes');
        $totalFiles = $allFiles->count();

        $categoryCounts = [
            'all' => $totalFiles,
            'shared' => $allFiles->where('is_public', true)->count(),
            'received' => $allFiles->filter(fn ($f) => ! empty($f->upload_link_id) || ! empty($f->uploader_name))->count(),
            'document' => $allFiles->where('category', 'document')->count(),
            'image' => $allFiles->where('category', 'image')->count(),
            'archive' => $allFiles->where('category', 'archive')->count(),
            'other' => $allFiles->where('category', 'other')->count(),
        ];

        // Source counts (Berkas Saya vs Dari Pihak Luar)
        $receivedFilesCount = $categoryCounts['received'];
        $myFilesCount = max(0, $totalFiles - $receivedFilesCount);
        $sourceCounts = [
            'all' => $totalFiles,
            'my' => $myFilesCount,
            'received' => $receivedFilesCount,
        ];

        // Storage quota calculation - Adapt to Google Drive real usage & limit
        $isGoogleConnected = $this->isGoogleDriveConnected();
        $gDriveQuota = $this->getGoogleDriveQuotaInfo();

        if ($gDriveQuota && $gDriveQuota['limit_bytes'] > 0) {
            $quotaBytes = (int) $gDriveQuota['limit_bytes'];
            $quotaMb = (int) round($quotaBytes / (1024 * 1024));

            if ($user->storage_quota_mb !== $quotaMb) {
                $user->update(['storage_quota_mb' => $quotaMb]);
            }

            $usedDisplayBytes = max($totalBytes, (int) ($gDriveQuota['usage_bytes'] ?? 0));
        } else {
            // Default 15 GB if Google Drive standard, or user configured quota
            $quotaMb = (int) ($user->storage_quota_mb ?: 15360);
            $quotaBytes = $quotaMb * 1024 * 1024;
            $usedDisplayBytes = $totalBytes;
        }

        $storagePercent = min(100, max(0, (int) round(($usedDisplayBytes / max(1, $quotaBytes)) * 100)));
        $remainingBytes = max(0, $quotaBytes - $usedDisplayBytes);

        $formattedQuotaSize = $this->driveStorage->formatBytes($quotaBytes, 0);
        $formattedRemainingSize = $this->driveStorage->formatBytes($remainingBytes, 1);
        $formattedTotalSize = $this->driveStorage->formatBytes($totalBytes, 1);
        $formattedUsedSize = $this->driveStorage->formatBytes($usedDisplayBytes, 1);
        $googleEmail = $gDriveQuota['email'] ?? null;

        $activeTab = $request->query('tab', 'files');
        $uploadLinks = $user->uploadLinks()->latest()->get();
        $allUserFolders = $user->folders()->orderBy('name')->get();

        return view('drive.index', compact(
            'files',
            'folders',
            'currentFolder',
            'breadcrumbs',
            'allUserFolders',
            'totalBytes',
            'totalFiles',
            'formattedTotalSize',
            'formattedUsedSize',
            'usedDisplayBytes',
            'quotaMb',
            'quotaBytes',
            'formattedQuotaSize',
            'formattedRemainingSize',
            'storagePercent',
            'categoryCounts',
            'activeCategory',
            'activeSource',
            'sourceCounts',
            'search',
            'uploadLinks',
            'activeTab',
            'targetFileId',
            'isGoogleConnected',
            'gDriveQuota',
            'googleEmail'
        ));
    }

    public function connectGoogle(Request $request)
    {
        $clientId = config('filesystems.disks.google.clientId');
        $clientSecret = config('filesystems.disks.google.clientSecret');
        if (empty($clientId) || empty($clientSecret)) {
            return redirect()->route('drive.index')->with('error', 'Google Client ID / Secret belum dikonfigurasi di server.');
        }

        $client = new Client;
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        $client->setRedirectUri(route('drive.callback'));
        $client->addScope(Drive::DRIVE);
        $client->setAccessType('offline');
        $client->setPrompt('consent select_account');

        return redirect()->away($client->createAuthUrl());
    }

    public function googleCallback(Request $request)
    {
        if ($request->has('code')) {
            $clientId = config('filesystems.disks.google.clientId');
            $clientSecret = config('filesystems.disks.google.clientSecret');

            $client = new Client;
            $client->setClientId($clientId);
            $client->setClientSecret($clientSecret);
            $client->setRedirectUri(route('drive.callback'));

            try {
                $token = $client->fetchAccessTokenWithAuthCode($request->get('code'));
            } catch (\Throwable $e) {
                Log::error('Google OAuth Token Fetch Exception: '.$e->getMessage());

                return redirect()->route('drive.index')->with('error', 'Gagal memperoleh token Google: '.$e->getMessage());
            }

            Log::info('Google OAuth Callback Token:', is_array($token) ? $token : ['raw' => $token]);

            if (isset($token['error'])) {
                $errMsg = $token['error_description'] ?? $token['error'];

                return redirect()->route('drive.index')->with('error', 'Google OAuth Error: '.$errMsg);
            }

            if (isset($token['refresh_token'])) {
                // 1. Save to JSON token file in storage (always writable on production)
                $tokenDir = storage_path('app');
                if (! is_dir($tokenDir)) {
                    @mkdir($tokenDir, 0755, true);
                }
                @file_put_contents(storage_path('app/google_drive_token.json'), json_encode($token, JSON_PRETTY_PRINT));

                // 2. Try saving to .env as well if writable
                try {
                    $envPath = base_path('.env');
                    if (file_exists($envPath) && is_writable($envPath)) {
                        $envContent = file_get_contents($envPath);
                        if (preg_match('/GOOGLE_DRIVE_REFRESH_TOKEN=(.*)/', $envContent)) {
                            $envContent = preg_replace('/GOOGLE_DRIVE_REFRESH_TOKEN=(.*)/', 'GOOGLE_DRIVE_REFRESH_TOKEN='.$token['refresh_token'], $envContent);
                        } else {
                            $envContent .= "\nGOOGLE_DRIVE_REFRESH_TOKEN=".$token['refresh_token']."\n";
                        }
                        @file_put_contents($envPath, $envContent);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Could not write to .env: '.$e->getMessage());
                }

                // 3. Clear cache and fetch quota immediately
                try {
                    Artisan::call('config:clear');
                } catch (\Throwable $e) {
                }

                Cache::forget('google_drive_quota_info');
                $quota = $this->getGoogleDriveQuotaInfo();
                $quotaText = '';
                if ($quota && $quota['limit_bytes'] > 0) {
                    $gb = round($quota['limit_bytes'] / (1024 * 1024 * 1024));
                    $quotaText = " Kapasitas otomatis disesuaikan dengan Google Drive ({$gb} GB)!";
                }

                return redirect()->route('drive.index')->with('success', 'Google Drive berhasil disambungkan!'.$quotaText);
            }

            $tokenFile = storage_path('app/google_drive_token.json');
            if (file_exists($tokenFile)) {
                $existing = json_decode(file_get_contents($tokenFile), true);
                if (! empty($existing['refresh_token'])) {
                    return redirect()->route('drive.index')->with('success', 'Google Drive telah aktif menggunakan token yang tersimpan.');
                }
            }

            return redirect()->route('drive.index')->with('error', 'Google tidak mengirimkan Refresh Token. Buka https://myaccount.google.com/connections, hapus izin swanflow, lalu klik Sambung Google lagi agar izin baru diterbitkan.');
        }

        return redirect()->route('drive.index')->with('error', 'Otorisasi Google Drive dibatalkan.');
    }

    /**
     * Read stored Google OAuth token JSON if present.
     *
     * @return array<string, mixed>|null
     */
    protected function readStoredGoogleToken(): ?array
    {
        return $this->driveStorage->readStoredGoogleToken();
    }

    /**
     * Resolve the active Google OAuth refresh token, prioritizing the live token file over .env.
     */
    protected function resolveGoogleRefreshToken(): ?string
    {
        return $this->driveStorage->resolveGoogleRefreshToken();
    }

    /**
     * Check if Google Drive is configured and authenticated.
     */
    public function isGoogleDriveConnected(): bool
    {
        return $this->driveStorage->isConnected();
    }

    /**
     * Resolve active storage disk (strictly 'google' when connected, local fallback only when disconnected).
     */
    public function resolveStorageDisk(): string
    {
        return $this->driveStorage->resolveTargetDisk();
    }

    /**
     * Determine which disk actually stores the given file.
     */
    public function getDiskForFile(StoredFile $file): string
    {
        try {
            if (Storage::disk('local')->exists($file->file_path)) {
                return 'local';
            }
        } catch (\Throwable $e) {
        }

        if ($this->isGoogleDriveConnected()) {
            try {
                if (Storage::disk('google')->exists($file->file_path)) {
                    return 'google';
                }
            } catch (\Throwable $e) {
                Log::warning("Could not check google disk for file {$file->id}: ".$e->getMessage());
            }
        }

        return config('filesystems.default', 'local');
    }

    /**
     * Get Google Drive Client instance.
     */
    protected function getGoogleClient(): ?Client
    {
        return $this->driveStorage->getGoogleClient();
    }

    /**
     * Fetch Google Drive real storage quota details (never caches null failures).
     */
    public function getGoogleDriveQuotaInfo(?string &$lastError = null): ?array
    {
        return $this->driveStorage->getQuotaInfo($lastError);
    }

    /**
     * Perform complete two-way synchronization between Google Drive, SwanDrive DB,
     * and Hostinger server cleanup (quota + push local + import cloud + prune ghosts + wipe server cache).
     */
    public function syncGoogleQuota(Request $request): RedirectResponse
    {
        if (! $this->isGoogleDriveConnected()) {
            return back()->with('error', 'Google Drive belum terhubung. Silakan sambungkan Google Drive terlebih dahulu.');
        }

        @set_time_limit(300);
        Cache::forget(GoogleDriveStorageService::QUOTA_CACHE_KEY);

        $lastError = null;
        $quota = $this->getGoogleDriveQuotaInfo($lastError);
        if (! $quota || ($quota['limit_bytes'] ?? 0) <= 0) {
            return back()->with('error', 'Gagal menyinkronkan Google Drive: '.($lastError ?: 'Koneksi API Google Drive ditolak. Silakan hubungkan ulang Google Drive.'));
        }

        $user = $request->user();
        $limitGb = round($quota['limit_bytes'] / (1024 * 1024 * 1024));
        $user->update(['storage_quota_mb' => (int) round($quota['limit_bytes'] / (1024 * 1024))]);

        try {
            $sync = $this->driveStorage->syncUserFiles($user);
        } catch (\Throwable $e) {
            Log::error('syncGoogleQuota file reconciliation failed: '.$e->getMessage());

            return back()->with('error', "Kuota Google Drive tersinkron ({$limitGb} GB), tetapi sinkronisasi data berkas gagal: ".Str::limit($e->getMessage(), 150));
        }

        $details = [];
        if ($sync['pushed_files'] > 0) {
            $details[] = "{$sync['pushed_files']} berkas lokal dipindahkan ke Google Drive";
        }
        if ($sync['pushed_thumbs'] > 0) {
            $details[] = "{$sync['pushed_thumbs']} thumbnail dipindahkan ke Google Drive";
        }
        if ($sync['imported_files'] > 0) {
            $details[] = "{$sync['imported_files']} berkas baru diimpor dari Google Drive";
        }
        if ($sync['updated_files'] > 0) {
            $details[] = "{$sync['updated_files']} metadata berkas diperbarui";
        }
        if ($sync['pruned_files'] > 0) {
            $details[] = "{$sync['pruned_files']} catatan berkas terhapus dibersihkan";
        }
        if ($sync['cleaned_local_files'] > 0) {
            $freed = $this->driveStorage->formatBytes($sync['cleaned_local_bytes']);
            $details[] = "{$sync['cleaned_local_files']} sisa file server Hostinger dikosongkan ({$freed})";
        }

        if (! empty($sync['errors'])) {
            $errorCount = count($sync['errors']);
            $summary = ! empty($details) ? ' ('.implode(', ', $details).')' : '';

            return back()->with('error', "Sinkronisasi Google Drive ({$limitGb} GB) selesai sebagian{$summary}, namun {$errorCount} berkas gagal diunggah. Periksa log server.");
        }

        if (empty($details)) {
            return back()->with('success', "Google Drive tersinkron penuh ({$limitGb} GB). Semua data berkas sudah cocok dan penyimpanan server Hostinger bersih (0 B).");
        }

        return back()->with('success', "Sinkronisasi Google Drive ({$limitGb} GB) selesai: ".implode(', ', $details).'.');
    }

    /**
     * Update user's storage quota limit.
     */
    public function updateQuota(Request $request): RedirectResponse
    {
        $request->validate([
            'storage_quota_mb' => ['required', 'integer', 'min:10', 'max:5242880'],
        ]);

        $request->user()->update([
            'storage_quota_mb' => (int) $request->input('storage_quota_mb'),
        ]);

        return redirect()->route('drive.index', ['tab' => $request->input('tab', 'files')])
            ->with('success', 'Kapasitas ruang penyimpanan berhasil diperbarui!');
    }

    /**
     * Store a new uploaded file to private storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:262144'], // up to 256 MB per file
            'file' => ['nullable', 'file', 'max:262144'],
            'title' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'folder_id' => ['nullable', 'integer', 'exists:folders,id'],
        ], [
            'files.*.max' => 'Ukuran salah satu berkas melebihi batas maksimal 256 MB.',
            'file.max' => 'Ukuran berkas melebihi batas maksimal 256 MB.',
        ]);

        $folderId = $request->input('folder_id');
        if ($folderId && ! $request->user()->folders()->where('id', $folderId)->exists()) {
            abort(403, 'Folder tidak valid.');
        }

        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            $uploadedFiles = (array) $request->file('files');
        } elseif ($request->hasFile('file')) {
            $uploadedFiles = [$request->file('file')];
        }

        if (empty($uploadedFiles)) {
            return back()->withErrors(['file' => 'Pilih setidaknya satu berkas untuk diunggah.']);
        }

        $isMultiple = count($uploadedFiles) > 1;
        $customTitle = $request->filled('title') ? trim($request->input('title')) : null;
        $notes = $request->input('notes');

        $user = $request->user();
        $disk = $this->resolveStorageDisk();
        $storedCount = 0;
        $failedErrors = [];

        foreach ($uploadedFiles as $uploadedFile) {
            if (! $uploadedFile) {
                continue;
            }

            $originalName = $uploadedFile->getClientOriginalName();
            $extension = $uploadedFile->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION);
            $mimeType = $uploadedFile->getClientMimeType();
            $sizeBytes = (int) $uploadedFile->getSize();
            $category = StoredFile::detectCategory($extension, $mimeType);

            // If user provided a custom title and only 1 file is uploaded, use it. Otherwise, use file's name.
            $title = (! $isMultiple && $customTitle)
                ? $customTitle
                : pathinfo($originalName, PATHINFO_FILENAME);

            $path = $this->driveStorage->buildFilePath($user->id, $originalName);

            try {
                // Stream directly from PHP temporary upload to target disk (zero Hostinger storage when Google Drive is active)
                $this->driveStorage->storeFromPath($uploadedFile->getRealPath(), $path, $disk);
            } catch (\Throwable $e) {
                Log::error("DriveController::store upload to [{$disk}] failed for {$originalName}: ".$e->getMessage());
                $failedErrors[] = "{$originalName} (".Str::limit($e->getMessage(), 100).')';

                continue;
            }

            $thumbnailPath = null;
            if ($category === 'image') {
                try {
                    $thumbnailPath = $this->driveStorage->generateWebpThumbnail($uploadedFile->getRealPath(), $user->id, $disk);
                } catch (\Throwable $e) {
                    Log::warning('Thumbnail generation error in DriveController::store: '.$e->getMessage());
                }
            }

            $user->storedFiles()->create([
                'folder_id' => $folderId,
                'title' => $title,
                'original_name' => $originalName,
                'file_path' => $path,
                'thumbnail_path' => $thumbnailPath,
                'mime_type' => $mimeType,
                'extension' => strtolower($extension),
                'size_bytes' => $sizeBytes,
                'category' => $category,
                'share_token' => Str::random(40),
                'is_public' => false,
                'download_count' => 0,
                'notes' => $notes,
            ]);

            $storedCount++;
        }

        $redirectParams = $folderId ? ['folder_id' => $folderId] : [];

        if ($storedCount === 0 && ! empty($failedErrors)) {
            return redirect()->route('drive.index', $redirectParams)
                ->with('error', 'Gagal mengunggah ke Google Drive: '.implode('; ', $failedErrors));
        }

        if (! empty($failedErrors)) {
            return redirect()->route('drive.index', $redirectParams)
                ->with('error', "{$storedCount} berkas tersimpan ke Google Drive, namun gagal mengunggah: ".implode('; ', $failedErrors));
        }

        $targetLabel = $disk === 'google' ? 'Google Drive' : 'SwanDrive';
        $successMsg = $storedCount > 1
            ? "{$storedCount} berkas berhasil disimpan ke {$targetLabel}!"
            : "File berhasil disimpan ke {$targetLabel}!";

        return redirect()->route('drive.index', $redirectParams)
            ->with('success', $successMsg);
    }

    /**
     * Create a new folder.
     */
    public function createFolder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:folders,id'],
            'color' => ['nullable', 'string', 'in:teal,emerald,purple,indigo,amber,rose,sky,slate'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $parentId = $validated['parent_id'] ?? null;
        if ($parentId && ! $request->user()->folders()->where('id', $parentId)->exists()) {
            abort(403, 'Folder induk tidak valid.');
        }

        $folder = $request->user()->folders()->create([
            'parent_id' => $parentId,
            'name' => trim($validated['name']),
            'color' => $validated['color'] ?? 'teal',
            'share_token' => Str::random(40),
            'is_public' => $request->boolean('is_public'),
            'description' => $validated['description'] ?? null,
        ]);

        $redirectParams = $parentId ? ['folder_id' => $parentId] : [];

        return redirect()->route('drive.index', $redirectParams)
            ->with('success', "Folder \"{$folder->name}\" berhasil dibuat!");
    }

    /**
     * Update an existing folder.
     */
    public function updateFolder(Request $request, Folder $folder): RedirectResponse
    {
        if ($folder->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'in:teal,emerald,purple,indigo,amber,rose,sky,slate'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $folder->update([
            'name' => trim($validated['name']),
            'color' => $validated['color'] ?? $folder->color,
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', "Folder \"{$folder->name}\" berhasil diperbarui!");
    }

    /**
     * Delete a folder and its contents recursively.
     */
    public function destroyFolder(Request $request, Folder $folder): RedirectResponse|JsonResponse
    {
        if ($folder->user_id !== $request->user()->id) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            abort(403, 'Akses ditolak.');
        }

        $parentId = $folder->parent_id;
        $folderName = $folder->name;

        $this->deleteFolderRecursively($folder);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Folder \"{$folderName}\" beserta isinya berhasil dihapus.",
            ]);
        }

        $redirectParams = $parentId ? ['folder_id' => $parentId] : [];

        return redirect()->route('drive.index', $redirectParams)
            ->with('success', "Folder \"{$folderName}\" beserta isinya berhasil dihapus.");
    }

    /**
     * Recursively delete folder, subfolders, and physical files.
     */
    protected function deleteFolderRecursively(Folder $folder): void
    {
        foreach ($folder->files as $file) {
            $this->driveStorage->deleteStoredFileMedia($file);
            $file->delete();
        }

        foreach ($folder->children as $child) {
            $this->deleteFolderRecursively($child);
        }

        $folder->delete();
    }

    /**
     * Toggle public sharing for a folder.
     */
    public function toggleFolderShare(Request $request, Folder $folder): JsonResponse|RedirectResponse
    {
        if ($folder->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        $newStatus = ! $folder->is_public;

        $folder->update([
            'is_public' => $newStatus,
            'share_token' => $folder->share_token ?: Str::random(40),
        ]);

        $message = $newStatus
            ? 'Tautan berbagi folder diaktifkan! Siap disalin atau dibagikan.'
            : 'Tautan berbagi folder dinonaktifkan.';

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_public' => $newStatus,
                'share_url' => $folder->share_url,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Move a file into another folder or root.
     */
    public function moveFile(Request $request, StoredFile $file): RedirectResponse
    {
        if ($file->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        $request->validate([
            'folder_id' => ['nullable', 'integer', 'exists:folders,id'],
        ]);

        $destinationFolderId = $request->input('folder_id');
        if ($destinationFolderId && ! $request->user()->folders()->where('id', $destinationFolderId)->exists()) {
            abort(403, 'Folder tujuan tidak valid.');
        }

        $file->update(['folder_id' => $destinationFolderId]);

        return back()->with('success', 'Berkas berhasil dipindahkan!');
    }

    /**
     * Preview / view the file inline without downloading.
     */
    public function preview(Request $request, StoredFile $file): Response
    {
        if ($file->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        return $this->respondWithFilePreview($file, $request->boolean('thumb'), false);
    }

    /**
     * Download the file for the owner.
     */
    public function download(Request $request, StoredFile $file): StreamedResponse
    {
        if ($file->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        $disk = $this->getDiskForFile($file);

        if (! Storage::disk($disk)->exists($file->file_path)) {
            $altDisk = ($disk === 'local') ? 'google' : 'local';
            if ($altDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                $disk = 'google';
            } elseif ($altDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                $disk = 'local';
            } else {
                abort(404, 'File fisik tidak ditemukan pada server.');
            }
        }

        $file->increment('download_count');

        try {
            return Storage::disk($disk)->download($file->file_path, $file->original_name);
        } catch (\Throwable $e) {
            Log::warning("DriveController download from [{$disk}] failed: ".$e->getMessage());
            $fallbackDisk = ($disk === 'google') ? 'local' : 'google';
            if ($fallbackDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                return Storage::disk('local')->download($file->file_path, $file->original_name);
            }
            if ($fallbackDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                return Storage::disk('google')->download($file->file_path, $file->original_name);
            }
            throw $e;
        }
    }

    /**
     * Toggle the public share/transfer link for a file.
     */
    public function toggleShare(Request $request, StoredFile $file): JsonResponse|RedirectResponse
    {
        if ($file->user_id !== $request->user()->id) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            abort(403, 'Akses ditolak.');
        }

        $newStatus = $request->has('is_public')
            ? $request->boolean('is_public')
            : ! $file->is_public;

        $file->update([
            'is_public' => $newStatus,
            'share_token' => $file->share_token ?: Str::random(40),
        ]);

        $message = $newStatus
            ? 'Tautan transfer diaktifkan! Siap disalin atau dibagikan.'
            : 'Tautan transfer dinonaktifkan.';

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_public' => $newStatus,
                'share_url' => $file->share_url,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Delete a file from disk and database.
     */
    public function destroy(Request $request, StoredFile $file): RedirectResponse|JsonResponse
    {
        if ($file->user_id !== $request->user()->id) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
            abort(403, 'Akses ditolak.');
        }

        $this->driveStorage->deleteStoredFileMedia($file);

        $file->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'File berhasil dihapus dari SwanDrive.',
            ]);
        }

        $redirect = $request->filled('tab')
            ? route('drive.index', ['tab' => $request->input('tab')])
            : route('drive.index');

        return redirect($redirect)->with('success', 'File berhasil dihapus dari SwanDrive.');
    }

    /**
     * Batch delete multiple files and/or folders simultaneously.
     */
    public function batchDestroy(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'file_ids' => ['nullable', 'array'],
            'file_ids.*' => ['integer'],
            'folder_ids' => ['nullable', 'array'],
            'folder_ids.*' => ['integer'],
        ]);

        $fileIds = $validated['file_ids'] ?? [];
        $folderIds = $validated['folder_ids'] ?? [];

        if (empty($fileIds) && empty($folderIds)) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada berkas atau folder yang dipilih untuk dihapus.',
                ], 422);
            }

            return back()->with('error', 'Tidak ada berkas atau folder yang dipilih untuk dihapus.');
        }

        $user = $request->user();
        $deletedFilesCount = 0;
        $deletedFoldersCount = 0;

        // 1. Delete selected files
        if (! empty($fileIds)) {
            $files = $user->storedFiles()->whereIn('id', $fileIds)->get();
            foreach ($files as $file) {
                $this->driveStorage->deleteStoredFileMedia($file);
                $file->delete();
                $deletedFilesCount++;
            }
        }

        // 2. Delete selected folders recursively
        if (! empty($folderIds)) {
            $folders = $user->folders()->whereIn('id', $folderIds)->get();
            foreach ($folders as $folder) {
                $this->deleteFolderRecursively($folder);
                $deletedFoldersCount++;
            }
        }

        $messageParts = [];
        if ($deletedFoldersCount > 0) {
            $messageParts[] = "{$deletedFoldersCount} folder";
        }
        if ($deletedFilesCount > 0) {
            $messageParts[] = "{$deletedFilesCount} berkas";
        }
        $summaryText = implode(' dan ', $messageParts).' berhasil dihapus dari SwanDrive.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $summaryText,
                'deleted_files_count' => $deletedFilesCount,
                'deleted_folders_count' => $deletedFoldersCount,
            ]);
        }

        return back()->with('success', $summaryText);
    }

    /**
     * Public page to view and receive a shared file.
     */
    public function sharedView(string $token): View
    {
        $file = StoredFile::where('share_token', $token)->firstOrFail();

        if (! $file->is_public) {
            abort(404, 'Tautan transfer ini tidak aktif atau telah dinonaktifkan oleh pemilik.');
        }

        return view('drive.share', compact('file'));
    }

    /**
     * Preview the shared file inline publicly.
     */
    public function sharedPreview(string $token): Response
    {
        $file = StoredFile::where('share_token', $token)->firstOrFail();

        if (! $file->is_public) {
            abort(404, 'Tautan transfer ini tidak aktif.');
        }

        return $this->respondWithFilePreview($file, request()->boolean('thumb'), true);
    }

    /**
     * Download the shared file publicly.
     */
    public function sharedDownload(string $token): StreamedResponse
    {
        $file = StoredFile::where('share_token', $token)->firstOrFail();

        if (! $file->is_public) {
            abort(404, 'Tautan transfer ini tidak aktif.');
        }

        $disk = $this->getDiskForFile($file);

        if (! Storage::disk($disk)->exists($file->file_path)) {
            $altDisk = ($disk === 'local') ? 'google' : 'local';
            if ($altDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                $disk = 'google';
            } elseif ($altDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                $disk = 'local';
            } else {
                abort(404, 'File fisik tidak ditemukan pada server.');
            }
        }

        $file->increment('download_count');

        try {
            return Storage::disk($disk)->download($file->file_path, $file->original_name);
        } catch (\Throwable $e) {
            Log::warning("Shared download from [{$disk}] failed: ".$e->getMessage());
            $fallbackDisk = ($disk === 'google') ? 'local' : 'google';
            if ($fallbackDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                return Storage::disk('local')->download($file->file_path, $file->original_name);
            }
            if ($fallbackDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                return Storage::disk('google')->download($file->file_path, $file->original_name);
            }
            throw $e;
        }
    }

    /**
     * Public page to view a shared folder.
     */
    public function sharedFolderView(string $token): View
    {
        $folder = Folder::where('share_token', $token)->firstOrFail();

        if (! $folder->is_public) {
            abort(404, 'Tautan transfer folder ini tidak aktif atau telah dinonaktifkan oleh pemilik.');
        }

        $files = $folder->files()->latest()->get();

        return view('drive.share_folder', compact('folder', 'files'));
    }

    /**
     * Preview a file inside a shared folder inline publicly.
     */
    public function sharedFolderPreview(string $token, StoredFile $file): Response
    {
        $folder = Folder::where('share_token', $token)->where('is_public', true)->firstOrFail();

        if ($file->folder_id !== $folder->id) {
            abort(404, 'Berkas tidak ditemukan dalam folder ini.');
        }

        return $this->respondWithFilePreview($file, request()->boolean('thumb'), true);
    }

    /**
     * Download a file inside a shared folder publicly.
     */
    public function sharedFolderDownload(string $token, StoredFile $file): StreamedResponse
    {
        $folder = Folder::where('share_token', $token)->where('is_public', true)->firstOrFail();

        if ($file->folder_id !== $folder->id) {
            abort(404, 'Berkas tidak ditemukan dalam folder ini.');
        }

        $disk = $this->getDiskForFile($file);

        if (! Storage::disk($disk)->exists($file->file_path)) {
            $altDisk = ($disk === 'local') ? 'google' : 'local';
            if ($altDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                $disk = 'google';
            } elseif ($altDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                $disk = 'local';
            } else {
                abort(404, 'File fisik tidak ditemukan pada server.');
            }
        }

        $file->increment('download_count');

        try {
            return Storage::disk($disk)->download($file->file_path, $file->original_name);
        } catch (\Throwable $e) {
            Log::warning("Shared folder download from [{$disk}] failed: ".$e->getMessage());
            $fallbackDisk = ($disk === 'google') ? 'local' : 'google';
            if ($fallbackDisk === 'local' && Storage::disk('local')->exists($file->file_path)) {
                return Storage::disk('local')->download($file->file_path, $file->original_name);
            }
            if ($fallbackDisk === 'google' && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
                return Storage::disk('google')->download($file->file_path, $file->original_name);
            }
            throw $e;
        }
    }

    /**
     * Download all files in a shared folder as a ZIP archive.
     */
    public function sharedFolderZip(string $token): StreamedResponse|BinaryFileResponse|RedirectResponse
    {
        $folder = Folder::where('share_token', $token)->where('is_public', true)->firstOrFail();
        $files = $folder->files;

        if ($files->isEmpty()) {
            return back()->with('error', 'Folder ini kosong, tidak ada berkas untuk diunduh.');
        }

        $zipFileName = Str::slug($folder->name).'_'.date('YmdHis').'.zip';
        $tempZipPath = tempnam(sys_get_temp_dir(), 'swanflow_zip_');
        $tempFiles = [];

        $filesAdded = 0;

        $zip = new ZipArchive;
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            foreach ($files as $file) {
                $disk = $this->getDiskForFile($file);
                if (Storage::disk($disk)->exists($file->file_path)) {
                    if ($disk === 'local') {
                        $zip->addFile(Storage::disk('local')->path($file->file_path), $file->original_name);
                        $filesAdded++;
                    } else {
                        // Download to temp file first to prevent OOM
                        $tempFile = tempnam(sys_get_temp_dir(), 'swanflow_file_');
                        $tempFiles[] = $tempFile;

                        $stream = Storage::disk($disk)->readStream($file->file_path);
                        $out = fopen($tempFile, 'w');
                        stream_copy_to_stream($stream, $out);
                        fclose($out);
                        fclose($stream);

                        $zip->addFile($tempFile, $file->original_name);
                        $filesAdded++;
                    }
                    $file->increment('download_count');
                }
            }
            $zip->close();
        }

        // Clean up temporary files after zip is closed
        foreach ($tempFiles as $tf) {
            @unlink($tf);
        }

        if ($filesAdded === 0 || ! file_exists($tempZipPath) || filesize($tempZipPath) === 0) {
            @unlink($tempZipPath);

            return back()->with('error', 'Tidak ada berkas fisik yang dapat diunduh dalam folder ini.');
        }

        return response()->download($tempZipPath, $zipFileName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Handle chunked file uploads for large files over cellular/high-latency networks.
     */
    public function uploadChunk(Request $request): JsonResponse
    {
        $request->validate([
            'chunk' => ['required', 'file', 'max:15360'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1'],
            'file_uuid' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'file_name' => ['required', 'string', 'max:255'],
            'folder_id' => ['nullable'],
            'title' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $folderId = $request->filled('folder_id') ? (int) $request->input('folder_id') : null;
        if ($folderId && ! $user->folders()->where('id', $folderId)->exists()) {
            return response()->json(['error' => 'Folder tidak valid'], 403);
        }

        $chunkIndex = (int) $request->input('chunk_index');
        $totalChunks = (int) $request->input('total_chunks');
        $fileUuid = $request->input('file_uuid');
        $originalName = $request->input('file_name');

        // Stage incoming chunks in OS temp directory (outside Hostinger private storage)
        $stagingDir = $this->driveStorage->getChunkStagingDirectory('u_'.$user->id, $fileUuid);
        $chunkFile = $request->file('chunk');
        $chunkFileName = "chunk_{$chunkIndex}.part";
        $chunkFile->move($stagingDir, $chunkFileName);

        // If not all chunks are uploaded yet, return progress status
        if ($chunkIndex + 1 < $totalChunks) {
            return response()->json([
                'status' => 'chunk_saved',
                'chunk_index' => $chunkIndex,
                'total_chunks' => $totalChunks,
                'progress' => round((($chunkIndex + 1) / $totalChunks) * 100),
            ]);
        }

        // All chunks arrived: assemble in OS temp dir and stream directly to target disk
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');
        ignore_user_abort(true);

        $assembledPath = $stagingDir.DIRECTORY_SEPARATOR.'assembled.tmp';

        try {
            $outHandle = fopen($assembledPath, 'wb');
            if (! $outHandle) {
                return response()->json(['error' => 'Gagal menyiapkan berkas sementara.'], 500);
            }

            try {
                for ($i = 0; $i < $totalChunks; $i++) {
                    $partPath = $stagingDir.DIRECTORY_SEPARATOR."chunk_{$i}.part";
                    if (! file_exists($partPath)) {
                        return response()->json(['error' => "Potongan berkas ke-{$i} hilang."], 400);
                    }

                    $inHandle = fopen($partPath, 'rb');
                    if ($inHandle) {
                        try {
                            while (! feof($inHandle)) {
                                $buffer = fread($inHandle, 1048576);
                                if ($buffer !== false && $buffer !== '') {
                                    fwrite($outHandle, $buffer);
                                }
                            }
                        } finally {
                            fclose($inHandle);
                        }
                    }
                    @unlink($partPath);
                }
            } finally {
                fclose($outHandle);
            }

            $sizeBytes = (int) filesize($assembledPath);

            // Storage Quota Enforcement
            $userQuotaBytes = ($user->storage_quota_mb ?: 15360) * 1024 * 1024;
            $currentUsedBytes = (int) $user->storedFiles()->sum('size_bytes');
            if (($currentUsedBytes + $sizeBytes) > $userQuotaBytes) {
                return response()->json(['error' => 'Kapasitas penyimpanan SwanDrive Anda tidak mencukupi untuk menyimpan berkas ini.'], 422);
            }

            $extension = pathinfo($originalName, PATHINFO_EXTENSION);
            $safeExtension = $extension ? strtolower($extension) : 'bin';
            $mimeType = @mime_content_type($assembledPath) ?: 'application/octet-stream';
            $category = StoredFile::detectCategory($safeExtension, $mimeType);

            $disk = $this->resolveStorageDisk();
            $finalRelativePath = $this->driveStorage->buildFilePath($user->id, $originalName);

            // Stream directly to Google Drive (or local only when Google Drive is disconnected)
            try {
                $this->driveStorage->storeFromPath($assembledPath, $finalRelativePath, $disk);
            } catch (\Throwable $e) {
                Log::error("uploadChunk direct upload to [{$disk}] failed: ".$e->getMessage());

                return response()->json([
                    'error' => 'Gagal mengunggah berkas ke Google Drive: '.Str::limit($e->getMessage(), 180),
                ], 502);
            }

            // Generate WebP thumbnail directly onto $disk (never stored on Hostinger when Google Drive is active)
            $thumbnailPath = null;
            if ($category === 'image') {
                try {
                    $thumbnailPath = $this->driveStorage->generateWebpThumbnail($assembledPath, $user->id, $disk);
                } catch (\Throwable $e) {
                    Log::warning('Thumbnail generation error in uploadChunk: '.$e->getMessage());
                }
            }

            $title = $request->filled('title')
                ? trim($request->input('title'))
                : pathinfo($originalName, PATHINFO_FILENAME);

            $storedFile = $user->storedFiles()->create([
                'folder_id' => $folderId,
                'title' => $title,
                'original_name' => $originalName,
                'file_path' => $finalRelativePath,
                'thumbnail_path' => $thumbnailPath,
                'mime_type' => $mimeType,
                'extension' => $safeExtension,
                'size_bytes' => $sizeBytes,
                'category' => $category,
                'share_token' => Str::random(40),
                'is_public' => false,
                'download_count' => 0,
                'notes' => $request->input('notes'),
            ]);
        } finally {
            // Guaranteed cleanup of chunks & assembled temp file on both success and error
            $this->driveStorage->removeDirectoryRecursively($stagingDir);
        }

        // Opportunistically clean abandoned chunks older than 2 hours
        $this->driveStorage->pruneStaleChunkDirectories(7200);

        $cloudSynced = $disk === 'google';
        $message = $cloudSynced
            ? 'Berkas berhasil diunggah langsung ke Google Drive!'
            : 'Berkas berhasil disimpan ke SwanDrive!';

        return response()->json([
            'status' => 'completed',
            'progress' => 100,
            'storage' => $disk,
            'cloud_synced' => $cloudSynced,
            'message' => $message,
            'file' => [
                'id' => $storedFile->id,
                'title' => $storedFile->title,
                'size_formatted' => $storedFile->formatted_size,
            ],
        ]);
    }

    /**
     * Abort and clean up temporary chunks when an upload is cancelled.
     */
    public function abortChunkUpload(Request $request): JsonResponse
    {
        $request->validate([
            'file_uuid' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]+$/'],
        ]);

        $user = $request->user();
        $fileUuid = $request->input('file_uuid');
        $stagingDir = $this->driveStorage->getChunkStagingDirectory('u_'.$user->id, $fileUuid);
        $this->driveStorage->removeDirectoryRecursively($stagingDir);

        // Also clean any legacy local temp_chunks directory
        Storage::disk('local')->deleteDirectory('temp_chunks/'.$user->id.'/'.$fileUuid);

        return response()->json(['status' => 'aborted']);
    }

    /**
     * Generate an optimized WebP thumbnail directly on the target storage disk.
     */
    protected function generateWebpThumbnail(string $sourcePath, int $userId, ?string $disk = null): ?string
    {
        return $this->driveStorage->generateWebpThumbnail($sourcePath, $userId, $disk ?: $this->resolveStorageDisk());
    }

    /**
     * Serve file inline preview or thumbnail directly from storage without re-caching onto Hostinger disk.
     */
    protected function respondWithFilePreview(StoredFile $file, bool $isThumb = false, bool $isPublic = false): Response
    {
        $cacheControl = $isPublic ? 'public, max-age=86400' : 'private, max-age=3600';

        // 1. Handle Thumbnail Request
        if ($isThumb) {
            // A. Check if pre-generated local thumbnail exists (local-only mode / legacy)
            if ($file->thumbnail_path && Storage::disk('local')->exists($file->thumbnail_path)) {
                $localThumbPath = Storage::disk('local')->path($file->thumbnail_path);
                if (! app()->environment('testing') && file_exists($localThumbPath)) {
                    return response()->file($localThumbPath, [
                        'Content-Type' => 'image/webp',
                        'Content-Disposition' => 'inline; filename="'.addslashes(pathinfo($file->original_name, PATHINFO_FILENAME)).'_thumb.webp"',
                        'Cache-Control' => 'public, max-age=86400',
                    ]);
                }

                return Storage::disk('local')->response($file->thumbnail_path, pathinfo($file->original_name, PATHINFO_FILENAME).'_thumb.webp', [
                    'Content-Type' => 'image/webp',
                    'Content-Disposition' => 'inline',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }

            // B. Stream thumbnail directly from Google Drive (never copy onto Hostinger disk)
            if ($file->thumbnail_path && $this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->thumbnail_path)) {
                $thumbHeaders = [
                    'Content-Type' => 'image/webp',
                    'Content-Disposition' => 'inline; filename="'.addslashes(pathinfo($file->original_name, PATHINFO_FILENAME)).'_thumb.webp"',
                    'Cache-Control' => 'public, max-age=86400',
                ];

                if (app()->environment('testing')) {
                    return Storage::disk('google')->response($file->thumbnail_path, pathinfo($file->original_name, PATHINFO_FILENAME).'_thumb.webp', $thumbHeaders);
                }

                return response()->stream(function () use ($file) {
                    $thumbStream = Storage::disk('google')->readStream($file->thumbnail_path);
                    if (is_resource($thumbStream)) {
                        try {
                            while (! feof($thumbStream)) {
                                echo fread($thumbStream, 262144);
                                if (ob_get_level() > 0) {
                                    ob_flush();
                                }
                                flush();
                            }
                        } finally {
                            fclose($thumbStream);
                        }
                    }
                }, 200, $thumbHeaders);
            }

            // C. On-the-fly thumbnail generation ONLY when Google Drive is disconnected and file is local
            if (! $this->isGoogleDriveConnected() && $file->category === 'image' && Storage::disk('local')->exists($file->file_path)) {
                $fullLocal = Storage::disk('local')->path($file->file_path);
                if (file_exists($fullLocal)) {
                    $genThumb = $this->generateWebpThumbnail($fullLocal, $file->user_id, 'local');
                    if ($genThumb && Storage::disk('local')->exists($genThumb)) {
                        $file->update(['thumbnail_path' => $genThumb]);
                        $localThumbPath = Storage::disk('local')->path($genThumb);
                        if (! app()->environment('testing') && file_exists($localThumbPath)) {
                            return response()->file($localThumbPath, [
                                'Content-Type' => 'image/webp',
                                'Content-Disposition' => 'inline',
                                'Cache-Control' => 'public, max-age=86400',
                            ]);
                        }
                    }
                }
            }

            // If not an image or thumbnail could not be produced, fallback to serving full file below
        }

        // 2. Handle Full File Preview
        // Priority A: Local Disk (Fastest, zero-latency, full HTTP 206 byte-range streaming for video/audio)
        if (Storage::disk('local')->exists($file->file_path)) {
            $localFullPath = Storage::disk('local')->path($file->file_path);
            $mimeType = $file->mime_type ?: (@mime_content_type($localFullPath) ?: 'application/octet-stream');

            if (! app()->environment('testing') && file_exists($localFullPath)) {
                return response()->file($localFullPath, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline; filename="'.addslashes($file->original_name).'"',
                    'Cache-Control' => $cacheControl,
                ]);
            }

            return Storage::disk('local')->response($file->file_path, $file->original_name, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="'.addslashes($file->original_name).'"',
                'Cache-Control' => $cacheControl,
            ]);
        }

        // Priority B: Google Drive Disk
        if ($this->isGoogleDriveConnected() && Storage::disk('google')->exists($file->file_path)) {
            $mimeType = $file->mime_type ?: (Storage::disk('google')->mimeType($file->file_path) ?: 'application/octet-stream');
            $size = $file->size_bytes ?: (Storage::disk('google')->fileSize($file->file_path) ?: null);

            $headers = [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="'.addslashes($file->original_name).'"',
                'Cache-Control' => $cacheControl,
            ];
            if ($size) {
                $headers['Content-Length'] = (string) $size;
            }

            if (app()->environment('testing')) {
                return Storage::disk('google')->response($file->file_path, $file->original_name, $headers);
            }

            return response()->stream(function () use ($file) {
                $stream = Storage::disk('google')->readStream($file->file_path);
                if (is_resource($stream)) {
                    while (! feof($stream)) {
                        echo fread($stream, 1048576); // 1MB chunk
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                    fclose($stream);
                }
            }, 200, $headers);
        }

        abort(404, 'File fisik tidak ditemukan pada server.');
    }
}
