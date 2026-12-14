<?php

namespace App\Services\Files;

use App\Models\FileObject;

/**
 * Virus/content scanner port (A08).
 *
 * R1 ships only a development stub ({@see DevScannerStub}); production must
 * wire ClamAV/ICAP before deploy. Downloads are gated on the returned status so
 * swapping the implementation never changes the safety contract.
 */
interface Scanner
{
    /**
     * @return string One of the FileObject::SCAN_* constants.
     */
    public function scan(string $content, FileObject $file): string;
}
