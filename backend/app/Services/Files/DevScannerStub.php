<?php

namespace App\Services\Files;

use App\Models\FileObject;

/**
 * Development-only scanner stub (A08).
 *
 * The real R1 stub contract: after MIME/size validation, mark the file clean.
 * To exercise the "rejected" path without any real malware, this stub flags
 * content containing a synthetic marker used only by tests and fixtures.
 *
 * This is explicitly a recorded R1 risk: production MUST replace it with
 * ClamAV/ICAP before accepting real uploads.
 */
final class DevScannerStub implements Scanner
{
    /**
     * Synthetic marker. Not real malware; used to prove the reject/quarantine
     * path in tests and fixtures.
     */
    public const REJECT_MARKER = 'ALMIRA-SYNTHETIC-SCAN-REJECT';

    public function scan(string $content, FileObject $file): string
    {
        if (str_contains($content, self::REJECT_MARKER)) {
            return FileObject::SCAN_REJECTED;
        }

        return FileObject::SCAN_CLEAN;
    }
}
