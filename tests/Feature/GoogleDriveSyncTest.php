<?php

namespace Tests\Feature;

use App\Models\Folder;
use App\Models\StoredFile;
use App\Models\UploadLink;
use App\Models\User;
use App\Services\GoogleDriveStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class GoogleDriveSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('google');
        config()->set('filesystems.disks.google.refreshToken', 'fake-google-refresh-token');
    }

    public function test_store_uploads_only_to_google_drive_and_leaves_zero_local_files(): void
    {
        $user = User::factory()->create();
        $image = UploadedFile::fake()->image('Foto Nota Belanja.png', 640, 480);

        $response = $this->actingAs($user)->post(route('drive.store'), [
            'file' => $image,
            'title' => 'Nota Belanja Cloud',
        ]);

        $response->assertRedirect(route('drive.index'));
        $response->assertSessionHas('success');

        $stored = StoredFile::where('user_id', $user->id)->first();
        $this->assertNotNull($stored);
        $this->assertStringStartsWith("drive/{$user->id}/foto-nota-belanja_", $stored->file_path);
        $this->assertStringEndsWith('.png', $stored->file_path);

        Storage::disk('google')->assertExists($stored->file_path);
        if ($stored->thumbnail_path) {
            Storage::disk('google')->assertExists($stored->thumbnail_path);
        }

        // Strict guarantee: zero files or thumbnails stored on Hostinger local disk
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_chunk_uploads_only_to_google_drive_with_zero_local_leftovers(): void
    {
        $user = User::factory()->create();
        $fileUuid = 'cloud_chunk_'.uniqid();

        $chunk0 = UploadedFile::fake()->createWithContent('c0.part', 'HELLO_CLOUD_');
        $res0 = $this->actingAs($user)->postJson(route('drive.upload-chunk'), [
            'chunk' => $chunk0,
            'chunk_index' => 0,
            'total_chunks' => 2,
            'file_uuid' => $fileUuid,
            'file_name' => 'Kontrak Kerja 2026.txt',
            'title' => 'Kontrak Kerja 2026',
        ]);
        $res0->assertOk()->assertJson(['status' => 'chunk_saved']);

        $chunk1 = UploadedFile::fake()->createWithContent('c1.part', 'STORAGE_ONLY');
        $res1 = $this->actingAs($user)->postJson(route('drive.upload-chunk'), [
            'chunk' => $chunk1,
            'chunk_index' => 1,
            'total_chunks' => 2,
            'file_uuid' => $fileUuid,
            'file_name' => 'Kontrak Kerja 2026.txt',
            'title' => 'Kontrak Kerja 2026',
        ]);

        $res1->assertOk()->assertJson([
            'status' => 'completed',
            'storage' => 'google',
            'cloud_synced' => true,
        ]);

        $stored = StoredFile::where('user_id', $user->id)->first();
        $this->assertNotNull($stored);
        Storage::disk('google')->assertExists($stored->file_path);
        $this->assertSame('HELLO_CLOUD_STORAGE_ONLY', Storage::disk('google')->get($stored->file_path));

        // Zero chunks, zero assembled files, zero thumbnails on local disk
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_chunk_failure_on_google_drive_leaves_zero_local_files_and_no_db_record(): void
    {
        $user = User::factory()->create();

        $this->partialMock(GoogleDriveStorageService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('storeFromPath')
                ->once()
                ->andThrow(new \RuntimeException('Google Drive API unreachable'));
        });

        $chunk = UploadedFile::fake()->createWithContent('c0.part', 'DATA_FAIL');
        $res = $this->actingAs($user)->postJson(route('drive.upload-chunk'), [
            'chunk' => $chunk,
            'chunk_index' => 0,
            'total_chunks' => 1,
            'file_uuid' => 'fail_cloud_'.uniqid(),
            'file_name' => 'gagal_cloud.txt',
        ]);

        $res->assertStatus(502);
        $res->assertJsonStructure(['error']);
        $this->assertDatabaseCount('stored_files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_drop_link_upload_and_chunk_upload_write_only_to_google_drive(): void
    {
        $user = User::factory()->create();
        $link = UploadLink::factory()->create([
            'user_id' => $user->id,
            'token' => 'cloud-drop-token-123',
            'max_files' => 10,
            'max_file_size_mb' => 25,
            'expires_at' => now()->addDays(2),
            'is_active' => true,
        ]);

        // 1. Standard Drop Link upload
        $file = UploadedFile::fake()->create('lampiran_klien.pdf', 120, 'application/pdf');
        $directRes = $this->post(route('drive.drop.upload', ['token' => $link->token]), [
            'file' => $file,
            'uploader_name' => 'Klien A',
        ]);
        $directRes->assertRedirect();
        $directRes->assertSessionHas('drop_success');

        // 2. Chunked Drop Link upload
        $chunkUuid = 'drop_cloud_'.uniqid();
        $this->postJson(route('drive.drop.upload-chunk', ['token' => $link->token]), [
            'chunk' => UploadedFile::fake()->createWithContent('p0.bin', 'CHUNK_ONE_'),
            'chunk_index' => 0,
            'total_chunks' => 2,
            'file_uuid' => $chunkUuid,
            'file_name' => 'berkas_klien.txt',
            'uploader_name' => 'Klien B',
        ])->assertOk();

        $chunkRes = $this->postJson(route('drive.drop.upload-chunk', ['token' => $link->token]), [
            'chunk' => UploadedFile::fake()->createWithContent('p1.bin', 'CHUNK_TWO'),
            'chunk_index' => 1,
            'total_chunks' => 2,
            'file_uuid' => $chunkUuid,
            'file_name' => 'berkas_klien.txt',
            'uploader_name' => 'Klien B',
        ]);
        $chunkRes->assertOk()->assertJson([
            'status' => 'completed',
            'storage' => 'google',
            'cloud_synced' => true,
        ]);

        $this->assertEquals(2, $link->fresh()->uploaded_files_count);
        $this->assertDatabaseCount('stored_files', 2);

        foreach (StoredFile::all() as $storedFile) {
            Storage::disk('google')->assertExists($storedFile->file_path);
        }

        // Strict guarantee: zero files on local disk
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_thumbnail_preview_streams_from_google_drive_without_caching_to_local_disk(): void
    {
        $user = User::factory()->create();
        $filePath = "drive/{$user->id}/gambar_cloud.png";
        $thumbPath = "drive/{$user->id}/thumbs/thumb_cloud.webp";

        Storage::disk('google')->put($filePath, 'fake-png-binary');
        Storage::disk('google')->put($thumbPath, 'RIFFxxxxWEBPVP8 ');

        $storedFile = StoredFile::factory()->create([
            'user_id' => $user->id,
            'original_name' => 'gambar_cloud.png',
            'file_path' => $filePath,
            'thumbnail_path' => $thumbPath,
            'category' => 'image',
            'mime_type' => 'image/png',
        ]);

        $response = $this->actingAs($user)->get(route('drive.preview', ['file' => $storedFile, 'thumb' => 1]));

        $response->assertOk();
        $this->assertSame('image/webp', $response->headers->get('content-type'));

        // Must NOT copy thumbnail back onto Hostinger local storage
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_destroy_deletes_file_and_thumbnail_from_both_google_and_local_disks(): void
    {
        $user = User::factory()->create();
        $filePath = "drive/{$user->id}/dual_file.png";
        $thumbPath = "drive/{$user->id}/thumbs/dual_thumb.webp";

        Storage::disk('google')->put($filePath, 'cloud-copy');
        Storage::disk('google')->put($thumbPath, 'cloud-thumb');
        Storage::disk('local')->put($filePath, 'local-copy');
        Storage::disk('local')->put($thumbPath, 'local-thumb');

        $storedFile = StoredFile::factory()->create([
            'user_id' => $user->id,
            'file_path' => $filePath,
            'thumbnail_path' => $thumbPath,
        ]);

        $response = $this->actingAs($user)->deleteJson(route('drive.destroy', $storedFile));

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseMissing('stored_files', ['id' => $storedFile->id]);
        Storage::disk('google')->assertMissing($filePath);
        Storage::disk('google')->assertMissing($thumbPath);
        Storage::disk('local')->assertMissing($filePath);
        Storage::disk('local')->assertMissing($thumbPath);
    }

    public function test_two_way_sync_reconciles_google_drive_and_cleans_hostinger_leftovers(): void
    {
        $user = User::factory()->create(['storage_quota_mb' => 15360]);

        // Mock only Google About API quota call; syncUserFiles runs fully against fake disks
        $this->partialMock(GoogleDriveStorageService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getQuotaInfo')
                ->andReturn([
                    'connected' => true,
                    'limit_bytes' => 400 * 1024 * 1024 * 1024,
                    'usage_bytes' => 120 * 1024 * 1024 * 1024,
                    'usage_in_drive_bytes' => 10 * 1024 * 1024 * 1024,
                    'email' => 'owner@example.com',
                    'display_name' => 'Owner',
                ]);
        });

        // A. Local file + thumbnail waiting to be pushed to Google Drive
        $pendingPath = "drive/{$user->id}/pending_upload.pdf";
        $pendingThumb = "drive/{$user->id}/thumbs/pending_thumb.webp";
        Storage::disk('local')->put($pendingPath, 'PENDING_PDF_CONTENT');
        Storage::disk('local')->put($pendingThumb, 'PENDING_THUMB');
        $pendingRecord = StoredFile::factory()->create([
            'user_id' => $user->id,
            'file_path' => $pendingPath,
            'thumbnail_path' => $pendingThumb,
            'size_bytes' => strlen('PENDING_PDF_CONTENT'),
        ]);

        // B. Cloud file whose DB size_bytes is stale and thumbnail no longer exists
        $stalePath = "drive/{$user->id}/updated_doc.txt";
        $realContent = str_repeat('A', 250);
        Storage::disk('google')->put($stalePath, $realContent);
        $staleRecord = StoredFile::factory()->create([
            'user_id' => $user->id,
            'file_path' => $stalePath,
            'thumbnail_path' => "drive/{$user->id}/thumbs/missing_thumb.webp",
            'size_bytes' => 10,
        ]);

        // C. Ghost DB record deleted directly in Google Drive
        $ghostRecord = StoredFile::factory()->create([
            'user_id' => $user->id,
            'file_path' => "drive/{$user->id}/deleted_in_gdrive.pdf",
        ]);

        // D. New file added directly into Google Drive inside nested folder
        $newCloudPath = 'Laporan/2026/spt_tahunan.pdf';
        Storage::disk('google')->put($newCloudPath, str_repeat('P', 512));

        // E. Other user's file + diagnostic ping + cloud thumbnail (must NOT be imported)
        Storage::disk('google')->put('drive/999/other_user.pdf', 'SECRET');
        Storage::disk('google')->put('drive/_swanflow_ping_12345.txt', 'ok');
        Storage::disk('google')->put("drive/{$user->id}/thumbs/unrelated_thumb.webp", 'WEBP');

        // F. Hostinger leftovers: orphaned file, orphaned thumbnail, legacy temp_chunks
        Storage::disk('local')->put("drive/{$user->id}/orphan_leftover.mp4", str_repeat('X', 1024));
        Storage::disk('local')->put("drive/{$user->id}/thumbs/orphan_thumb.webp", 'OLD_THUMB');
        Storage::disk('local')->put("temp_chunks/{$user->id}/old_uuid/chunk_0.part", 'ABANDONED_CHUNK');

        $response = $this->actingAs($user)->post(route('drive.sync-google-quota'));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Quota updated to 400 GB
        $this->assertEquals(409600, $user->fresh()->storage_quota_mb);

        // A: Pending file & thumbnail pushed to Google Drive and deleted from local
        Storage::disk('google')->assertExists($pendingPath);
        Storage::disk('google')->assertExists($pendingThumb);
        $this->assertDatabaseHas('stored_files', ['id' => $pendingRecord->id]);

        // B: Metadata size reconciled and missing thumbnail_path cleared
        $this->assertEquals(250, $staleRecord->fresh()->size_bytes);
        $this->assertNull($staleRecord->fresh()->thumbnail_path);

        // C: Ghost DB record pruned
        $this->assertDatabaseMissing('stored_files', ['id' => $ghostRecord->id]);

        // D: New cloud file imported with nested folder structure Laporan -> 2026
        $parentFolder = Folder::where('user_id', $user->id)->whereNull('parent_id')->where('name', 'Laporan')->first();
        $this->assertNotNull($parentFolder);
        $childFolder = Folder::where('user_id', $user->id)->where('parent_id', $parentFolder->id)->where('name', '2026')->first();
        $this->assertNotNull($childFolder);

        $this->assertDatabaseHas('stored_files', [
            'user_id' => $user->id,
            'folder_id' => $childFolder->id,
            'file_path' => $newCloudPath,
            'original_name' => 'spt_tahunan.pdf',
            'size_bytes' => 512,
            'category' => 'document',
        ]);

        // E: Other user's file, ping file, and thumbnails were NOT imported
        $this->assertDatabaseMissing('stored_files', ['file_path' => 'drive/999/other_user.pdf']);
        $this->assertDatabaseMissing('stored_files', ['file_path' => 'drive/_swanflow_ping_12345.txt']);
        $this->assertDatabaseMissing('stored_files', ['file_path' => "drive/{$user->id}/thumbs/unrelated_thumb.webp"]);

        // F: Hostinger local disk is 100% clean (zero files left!)
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_drive_index_displays_real_google_drive_usage_and_sync_button(): void
    {
        $user = User::factory()->create();

        $this->partialMock(GoogleDriveStorageService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getQuotaInfo')
                ->andReturn([
                    'connected' => true,
                    'limit_bytes' => 400 * 1024 * 1024 * 1024,
                    'usage_bytes' => 286 * 1024 * 1024 * 1024,
                    'usage_in_drive_bytes' => 5 * 1024 * 1024 * 1024,
                    'email' => 'cloud@swanflow.space',
                    'display_name' => 'SwanFlow Cloud',
                ]);
        });

        $response = $this->actingAs($user)->get(route('drive.index'));

        $response->assertOk();
        $response->assertSee('Google Drive Aktif (cloud@swanflow.space)');
        $response->assertSee('Sinkronkan Drive');
        $response->assertSee('286 GB');
        $response->assertSee('400 GB');
    }
}
