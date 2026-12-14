<?php

namespace App\Services\Files;

use App\Models\FileObject;
use App\Models\TenantContext;
use Carbon\CarbonInterface;
use Closure;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Private file storage baseline (A07/A08, AC-X07, AC-P07-4).
 *
 * Bytes are written to a private disk; only metadata is persisted. Every
 * operation requires an **active tenant context** that matches the target
 * tenant, and the owner (`owner_type`/`owner_id`) must resolve to a registered
 * model row in that tenant. The per-owner file limit is enforced inside a
 * transaction while holding a row lock on the owner, so concurrent uploads
 * cannot exceed five files.
 *
 * Downloads are gated by scan status, expiry, byte existence, and an
 * authorization callback (no route lives here yet). Pending or rejected files
 * are never served.
 */
final class FileService
{
    public const MAX_FILES = 5;

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const DEFAULT_DISK = 'local';

    /**
     * Extension => allowed detected/declared MIME types (A07 allowlist).
     *
     * @var array<string, list<string>>
     */
    private const EXTENSION_MIME = [
        'jpg' => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png' => ['image/png'],
        'pdf' => ['application/pdf'],
        'csv' => ['text/csv', 'application/csv', 'text/plain', 'application/vnd.ms-excel'],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
        ],
    ];

    private readonly Scanner $scanner;

    public function __construct(?Scanner $scanner = null)
    {
        $this->scanner = $scanner ?? new DevScannerStub;
    }

    /**
     * Validate and store an upload, returning metadata in `pending` scan state.
     *
     * @throws FileValidationException
     */
    public function store(
        UploadedFile $file,
        string $tenantId,
        string $ownerType,
        string $ownerId,
        ?DateTimeInterface $expiresAt = null,
        string $disk = self::DEFAULT_DISK,
    ): FileObject {
        $this->assertActiveTenant($tenantId);
        $this->assertUlid($tenantId);
        $this->assertUlid($ownerId);

        if (FileOwnerRegistry::modelFor($ownerType) === null) {
            throw FileValidationException::ownerNotAllowed();
        }

        if (! $file->isValid()) {
            throw FileValidationException::uploadFailed();
        }

        $realPath = $file->getRealPath();
        $contents = $realPath !== false ? file_get_contents($realPath) : false;

        if (! is_string($contents) || $contents === '') {
            throw FileValidationException::empty();
        }

        $size = strlen($contents);

        if ($size > self::MAX_BYTES) {
            throw FileValidationException::tooLarge(self::MAX_BYTES);
        }

        [$extension, $mimeType] = $this->resolveType($file);

        $normalized = $this->normalizeName($file->getClientOriginalName(), $extension);
        $storageKey = $this->storageKey($tenantId, $ownerType, $ownerId, $extension);

        return DB::transaction(function () use (
            $tenantId, $ownerType, $ownerId, $disk, $storageKey, $contents, $size, $mimeType, $normalized, $expiresAt,
        ): FileObject {
            // Row-lock the owner so the 5-file cap is serialized per owner and
            // ownership is verified against the active tenant.
            $this->lockOwner($tenantId, $ownerType, $ownerId);

            $existing = FileObject::query()
                ->forTenant($tenantId)
                ->where('owner_type', $ownerType)
                ->where('owner_id', $ownerId)
                ->count();

            if ($existing >= self::MAX_FILES) {
                throw FileValidationException::tooManyFiles(self::MAX_FILES);
            }

            Storage::disk($disk)->put($storageKey, $contents);

            $fileObject = new FileObject;
            $fileObject->forceFill([
                'tenant_id' => $tenantId,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'storage_disk' => $disk,
                'storage_key' => $storageKey,
                'original_name' => $normalized,
                'mime_type' => $mimeType,
                'size_bytes' => $size,
                'checksum_sha256' => hash('sha256', $contents),
                'scan_status' => FileObject::SCAN_PENDING,
                'visibility' => FileObject::VISIBILITY_PRIVATE,
                'expires_at' => $expiresAt,
            ]);

            try {
                $fileObject->save();
            } catch (Throwable $exception) {
                Storage::disk($disk)->delete($storageKey);

                throw $exception;
            }

            return $fileObject;
        });
    }

    /**
     * Run the configured scanner and persist its verdict.
     */
    public function scan(FileObject $file): FileObject
    {
        $this->assertActiveTenant($file->tenant_id);

        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        $status = is_string($content)
            ? $this->scanner->scan($content, $file)
            : FileObject::SCAN_REJECTED;

        $file->forceFill(['scan_status' => $status])->save();

        return $file;
    }

    /**
     * Throw when the file must not be served (scan/expiry/bytes/tenant).
     *
     * @throws FileDownloadDeniedException
     */
    public function assertDownloadable(FileObject $file, ?CarbonInterface $now = null): void
    {
        try {
            $this->assertActiveTenant($file->tenant_id);
        } catch (FileValidationException) {
            throw FileDownloadDeniedException::forbidden();
        }

        if (! $file->scanPassed()) {
            throw FileDownloadDeniedException::notClean();
        }

        if ($file->visibility !== FileObject::VISIBILITY_PRIVATE) {
            throw FileDownloadDeniedException::unavailable();
        }

        if ($file->isExpired($now)) {
            throw FileDownloadDeniedException::expired();
        }

        if (! Storage::disk($file->storage_disk)->exists($file->storage_key)) {
            throw FileDownloadDeniedException::missing();
        }
    }

    /**
     * Authorized download read. The caller passes an authorization closure
     * (Policy check) so permission is rechecked at download time even if the
     * user's role changed after the link was produced.
     *
     * @param  Closure(FileObject): bool  $authorize
     *
     * @throws FileDownloadDeniedException
     */
    public function downloadContent(FileObject $file, Closure $authorize, ?CarbonInterface $now = null): string
    {
        if (! $authorize($file)) {
            throw FileDownloadDeniedException::forbidden();
        }

        $this->assertDownloadable($file, $now);

        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        if (! is_string($content)) {
            throw FileDownloadDeniedException::missing();
        }

        return $content;
    }

    /**
     * Delete expired files and their bytes. Intended for a scheduled system
     * job, so it runs without tenant scope but still filters explicitly.
     */
    public function purgeExpired(?CarbonInterface $now = null, ?string $tenantId = null): int
    {
        $cutoff = $now ?? now();

        return TenantContext::runWithoutTenant(function () use ($cutoff, $tenantId): int {
            $query = FileObject::query()
                ->withoutGlobalScopes()
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $cutoff);

            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }

            $purged = 0;

            foreach ($query->get() as $file) {
                Storage::disk($file->storage_disk)->delete($file->storage_key);
                $file->delete();
                $purged++;
            }

            return $purged;
        });
    }

    private function assertActiveTenant(string $tenantId): void
    {
        if (! TenantContext::hasTenant() || TenantContext::tenantId() !== $tenantId) {
            throw FileValidationException::inactiveTenant();
        }
    }

    private function assertUlid(string $value): void
    {
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $value) !== 1) {
            throw FileValidationException::invalidIdentifier();
        }
    }

    private function lockOwner(string $tenantId, string $ownerType, string $ownerId): void
    {
        $modelClass = FileOwnerRegistry::modelFor($ownerType);

        if ($modelClass === null) {
            throw FileValidationException::ownerNotAllowed();
        }

        $owner = $modelClass::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereKey($ownerId)
            ->lockForUpdate()
            ->first();

        if ($owner === null) {
            throw FileValidationException::ownerNotFound();
        }
    }

    /**
     * @return array{0: string, 1: string} Normalized extension and MIME type.
     */
    private function resolveType(UploadedFile $file): array
    {
        $original = $file->getClientOriginalName();
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if (! array_key_exists($extension, self::EXTENSION_MIME)) {
            throw FileValidationException::mimeNotAllowed();
        }

        $mimeType = $this->pickMime($this->detectMime($file), $file->getClientMimeType());

        if (! in_array($mimeType, self::EXTENSION_MIME[$extension], true)) {
            throw FileValidationException::mimeNotAllowed();
        }

        return [$extension, $mimeType];
    }

    /**
     * Content-based magic detection. Symfony's guesser falls back to the file
     * extension, which would let a renamed non-PDF pass; finfo reads the bytes.
     */
    private function detectMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if ($path !== false && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo !== false) {
                $detected = finfo_file($finfo, $path);
                finfo_close($finfo);

                if (is_string($detected) && $detected !== '') {
                    return $this->normalizeMime($detected);
                }
            }
        }

        return $this->normalizeMime($file->getMimeType());
    }

    private function pickMime(?string $detected, ?string $declared): string
    {
        $detected = $this->normalizeMime($detected);

        if ($detected !== '' && $detected !== 'application/octet-stream') {
            return $detected;
        }

        return $this->normalizeMime($declared);
    }

    private function normalizeMime(?string $mime): string
    {
        if ($mime === null) {
            return '';
        }

        $parts = explode(';', $mime, 2);

        return strtolower(trim($parts[0]));
    }

    private function normalizeName(string $originalName, string $extension): string
    {
        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $base = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $base);
        $base = trim($base, '._-');

        if ($base === '') {
            $base = 'file';
        }

        $base = (string) Str::limit($base, 120, '');

        return $base.'.'.$extension;
    }

    private function storageKey(string $tenantId, string $ownerType, string $ownerId, string $extension): string
    {
        $safeOwnerType = (string) preg_replace('/[^a-z0-9_]/', '', strtolower($ownerType));

        return sprintf(
            'files/%s/%s/%s/%s.%s',
            $tenantId,
            $safeOwnerType === '' ? 'owner' : $safeOwnerType,
            $ownerId,
            (string) Str::ulid(),
            $extension,
        );
    }
}
