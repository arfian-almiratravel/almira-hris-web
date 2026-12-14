<?php

namespace App\Domain\Leave;

use App\Domain\Leave\Exceptions\AttachmentNotReadyException;
use App\Models\FileObject;
use App\Models\LeaveRequest;
use App\Services\Files\FileOwnerRegistry;
use App\Services\Files\FileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Draft attachment lifecycle for leave requests (A07/A08, T14 §3.1).
 *
 * Files are stored privately through T10 `FileService` (allowlist, size, MIME,
 * checksum, normalized name) and scanned immediately by the configured scanner
 * stub. Submit is blocked while any attachment is not `clean`.
 */
final class LeaveAttachmentService
{
    public const OWNER_TYPE = 'leave_request';

    public function __construct(private readonly FileService $files)
    {
        FileOwnerRegistry::register(self::OWNER_TYPE, LeaveRequest::class);
    }

    /**
     * @param  array<int, UploadedFile>  $uploads
     * @return list<FileObject>
     */
    public function storeMany(LeaveRequest $request, array $uploads): array
    {
        $stored = [];

        foreach ($uploads as $upload) {
            $file = $this->files->store(
                file: $upload,
                tenantId: (string) $request->tenant_id,
                ownerType: self::OWNER_TYPE,
                ownerId: (string) $request->id,
            );

            $stored[] = $this->files->scan($file);
        }

        return $stored;
    }

    /**
     * @return Collection<int, FileObject>
     */
    public function listFor(LeaveRequest $request): Collection
    {
        return FileObject::query()
            ->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $request->id)
            ->orderBy('created_at')
            ->get();
    }

    public function find(LeaveRequest $request, string $fileId): ?FileObject
    {
        $file = FileObject::query()
            ->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $request->id)
            ->whereKey($fileId)
            ->first();

        return $file instanceof FileObject ? $file : null;
    }

    /**
     * @throws AttachmentNotReadyException
     */
    public function assertAllClean(LeaveRequest $request): void
    {
        $unsafe = FileObject::query()
            ->where('owner_type', self::OWNER_TYPE)
            ->where('owner_id', $request->id)
            ->where('scan_status', '!=', FileObject::SCAN_CLEAN)
            ->exists();

        if ($unsafe) {
            throw new AttachmentNotReadyException;
        }
    }

    public function subject(FileObject $file, LeaveRequest $request): LeaveAttachmentSubject
    {
        return new LeaveAttachmentSubject($file, $request);
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(FileObject $file, bool $canDownload): array
    {
        $clean = $file->scan_status === FileObject::SCAN_CLEAN;

        return [
            'id' => $file->id,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size_bytes' => (int) $file->size_bytes,
            'scan_status' => $file->scan_status,
            'download_url' => $clean && $canDownload
                ? route('leave.attachments.download', [
                    'leaveRequest' => $file->owner_id,
                    'attachment' => $file->id,
                ])
                : null,
            'created_at' => $file->created_at->format('d-m-Y H:i'),
        ];
    }
}
