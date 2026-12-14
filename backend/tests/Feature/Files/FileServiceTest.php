<?php

namespace Tests\Feature\Files;

use App\Models\FileObject;
use App\Services\Files\DevScannerStub;
use App\Services\Files\FileDownloadDeniedException;
use App\Services\Files\FileService;
use App\Services\Files\FileValidationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class FileServiceTest extends FilesTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const CSV = "employee,date\nSynthetic One,2026-01-01\n";

    private function png(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        );
    }

    private function upload(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_valid_pdf_upload_is_pending_private_and_checksummed(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        $stored = app(FileService::class)->store(
            $this->upload('Contract Final.PDF', self::PDF),
            $tenant->id,
            'employee',
            $owner->id,
        );

        $this->assertSame(FileObject::SCAN_PENDING, $stored->scan_status);
        $this->assertSame(FileObject::VISIBILITY_PRIVATE, $stored->visibility);
        $this->assertSame('local', $stored->storage_disk);
        $this->assertSame('application/pdf', $stored->mime_type);
        $this->assertSame(strlen(self::PDF), $stored->size_bytes);
        $this->assertSame(hash('sha256', self::PDF), $stored->checksum_sha256);
        $this->assertSame('Contract_Final.pdf', $stored->original_name);

        $this->assertTrue(Storage::disk('local')->exists($stored->storage_key));

        $serialized = json_encode($stored->toArray()) ?: '';
        $this->assertStringNotContainsString('storage_key', $serialized);
    }

    public function test_png_and_csv_allowlisted_types_are_accepted(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        $png = $service->store($this->upload('photo.png', $this->png()), $tenant->id, 'employee', $owner->id);
        $csv = $service->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', $owner->id);

        $this->assertSame('image/png', $png->mime_type);
        $this->assertContains($csv->mime_type, ['text/plain', 'text/csv']);
        $this->assertSame(2, FileObject::query()->count());
    }

    public function test_mime_mismatch_is_rejected(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        $this->expectException(FileValidationException::class);

        app(FileService::class)->store(
            $this->upload('fake.pdf', 'this is plain text, not a pdf'),
            $tenant->id,
            'employee',
            $owner->id,
        );
    }

    public function test_non_allowlisted_extension_is_rejected(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        $this->expectException(FileValidationException::class);

        app(FileService::class)->store(
            $this->upload('notes.txt', 'plain notes'),
            $tenant->id,
            'employee',
            $owner->id,
        );
    }

    public function test_oversized_file_is_rejected(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        $oversized = str_repeat('a', FileService::MAX_BYTES + 1);

        try {
            app(FileService::class)->store(
                $this->upload('big.csv', $oversized),
                $tenant->id,
                'employee',
                $owner->id,
            );

            $this->fail('Expected the oversized upload to be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('too_large', $exception->reason);
        }

        $this->assertSame(0, FileObject::withoutGlobalScopes()->count());
    }

    public function test_at_most_five_files_per_owner(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        for ($i = 0; $i < FileService::MAX_FILES; $i++) {
            $service->store($this->upload("file-{$i}.csv", self::CSV), $tenant->id, 'employee', $owner->id);
        }

        try {
            $service->store($this->upload('one-too-many.csv', self::CSV), $tenant->id, 'employee', $owner->id);

            $this->fail('Expected the sixth upload to be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('too_many_files', $exception->reason);
        }

        $this->assertSame(FileService::MAX_FILES, FileObject::query()->count());
    }

    public function test_store_requires_an_active_tenant_context(): void
    {
        $tenant = $this->makeTenant();
        $owner = $this->makeOwner($tenant);

        try {
            app(FileService::class)->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', $owner->id);
            $this->fail('Upload without tenant context must be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('inactive_tenant', $exception->reason);
        }
    }

    public function test_store_rejects_a_context_for_another_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $owner = $this->makeOwner($alpha);

        $this->actAsTenant($beta);

        try {
            app(FileService::class)->store($this->upload('data.csv', self::CSV), $alpha->id, 'employee', $owner->id);
            $this->fail('Cross-tenant context upload must be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('inactive_tenant', $exception->reason);
        }
    }

    public function test_store_rejects_an_owner_from_another_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $foreignOwner = $this->makeOwner($beta);

        $this->actAsTenant($alpha);

        try {
            app(FileService::class)->store($this->upload('data.csv', self::CSV), $alpha->id, 'employee', $foreignOwner->id);
            $this->fail('Owner from another tenant must be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('owner_not_found', $exception->reason);
        }

        $this->assertSame(0, FileObject::withoutGlobalScopes()->count());
    }

    public function test_store_rejects_unregistered_owner_type_and_non_ulid_ids(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        try {
            app(FileService::class)->store($this->upload('data.csv', self::CSV), $tenant->id, 'unknown_owner', $owner->id);
            $this->fail('Unregistered owner type must be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('owner_not_allowed', $exception->reason);
        }

        try {
            app(FileService::class)->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', '../../etc/passwd');
            $this->fail('Non-ULID owner id must be rejected.');
        } catch (FileValidationException $exception) {
            $this->assertSame('invalid_identifier', $exception->reason);
        }
    }

    public function test_pending_file_is_not_downloadable(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        $stored = $service->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', $owner->id);

        $this->assertFalse($stored->isDownloadable());

        try {
            $service->assertDownloadable($stored);
            $this->fail('Pending file must not be downloadable.');
        } catch (FileDownloadDeniedException $exception) {
            $this->assertSame('not_clean', $exception->reason);
        }

        $this->expectException(FileDownloadDeniedException::class);
        $service->downloadContent($stored, static fn (): bool => true);
    }

    public function test_rejected_file_is_not_downloadable(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        $stored = $service->store(
            $this->upload('infected.csv', self::CSV."\n".DevScannerStub::REJECT_MARKER),
            $tenant->id,
            'employee',
            $owner->id,
        );

        $scanned = $service->scan($stored);

        $this->assertSame(FileObject::SCAN_REJECTED, $scanned->scan_status);
        $this->assertFalse($scanned->isDownloadable());

        try {
            $service->downloadContent($scanned, static fn (): bool => true);
            $this->fail('Rejected file must not be downloadable.');
        } catch (FileDownloadDeniedException $exception) {
            $this->assertSame('not_clean', $exception->reason);
        }
    }

    public function test_clean_file_downloads_only_with_authorization(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        $stored = $service->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', $owner->id);
        $scanned = $service->scan($stored);

        $this->assertSame(FileObject::SCAN_CLEAN, $scanned->scan_status);
        $this->assertTrue($scanned->isDownloadable());

        $content = $service->downloadContent($scanned, static fn (): bool => true);
        $this->assertSame(self::CSV, $content);

        try {
            $service->downloadContent($scanned, static fn (): bool => false);
            $this->fail('Unauthorized download must be denied.');
        } catch (FileDownloadDeniedException $exception) {
            $this->assertSame('forbidden', $exception->reason);
        }
    }

    public function test_download_is_denied_when_tenant_context_does_not_match(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->actAsTenant($alpha);
        $owner = $this->makeOwner($alpha);

        $stored = app(FileService::class)->store($this->upload('data.csv', self::CSV), $alpha->id, 'employee', $owner->id);
        $scanned = app(FileService::class)->scan($stored);

        $this->actAsTenant($beta);

        try {
            app(FileService::class)->downloadContent($scanned, static fn (): bool => true);
            $this->fail('Cross-tenant download must be denied.');
        } catch (FileDownloadDeniedException $exception) {
            $this->assertSame('forbidden', $exception->reason);
        }
    }

    public function test_expired_file_is_not_downloadable(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);
        $service = app(FileService::class);

        $stored = $service->store(
            $this->upload('data.csv', self::CSV),
            $tenant->id,
            'employee',
            $owner->id,
            expiresAt: now()->subMinute(),
        );

        $scanned = $service->scan($stored);

        $this->assertTrue($scanned->scanPassed());
        $this->assertFalse($scanned->isDownloadable());

        try {
            $service->assertDownloadable($scanned);
            $this->fail('Expired file must not be downloadable.');
        } catch (FileDownloadDeniedException $exception) {
            $this->assertSame('expired', $exception->reason);
        }
    }

    public function test_cleanup_purges_expired_files_and_bytes(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $ownerA = $this->makeOwner($tenant, 'EMP-001');
        $ownerB = $this->makeOwner($tenant, 'EMP-002');
        $service = app(FileService::class);

        $expired = $service->store(
            $this->upload('old.csv', self::CSV),
            $tenant->id,
            'employee',
            $ownerA->id,
            expiresAt: now()->subDay(),
        );

        $active = $service->store(
            $this->upload('new.csv', self::CSV),
            $tenant->id,
            'employee',
            $ownerB->id,
            expiresAt: now()->addDay(),
        );

        $this->assertTrue(Storage::disk('local')->exists($expired->storage_key));

        $purged = $service->purgeExpired();

        $this->assertSame(1, $purged);
        $this->assertFalse(Storage::disk('local')->exists($expired->storage_key));
        $this->assertTrue(Storage::disk('local')->exists($active->storage_key));
        $this->assertSame(1, FileObject::withoutGlobalScopes()->count());
    }

    public function test_files_are_tenant_scoped(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->actAsTenant($alpha);
        $owner = $this->makeOwner($alpha);

        app(FileService::class)->store($this->upload('alpha.csv', self::CSV), $alpha->id, 'employee', $owner->id);

        $this->assertSame(1, FileObject::query()->count());
        $this->assertSame(0, FileObject::query()->forTenant($beta->id)->count());

        $this->actAsTenant($beta);
        $this->assertSame(0, FileObject::query()->count());
    }

    public function test_storage_key_contains_only_validated_ulids(): void
    {
        $tenant = $this->makeTenant();
        $this->actAsTenant($tenant);
        $owner = $this->makeOwner($tenant);

        $stored = app(FileService::class)->store($this->upload('data.csv', self::CSV), $tenant->id, 'employee', $owner->id);

        $this->assertMatchesRegularExpression(
            '#^files/[0-9A-Z]{26}/employee/[0-9A-Z]{26}/[0-9A-Z]{26}\.csv$#i',
            $stored->storage_key,
        );
        $this->assertStringContainsString($tenant->id, $stored->storage_key);
        $this->assertStringContainsString($owner->id, $stored->storage_key);
        $this->assertStringNotContainsString('..', $stored->storage_key);
    }
}
