<?php

namespace App\Models\Concerns;

/**
 * Private file attached to a request (T14). Files are downloadable only after
 * the scan status is `clean` and the actor still passes the request policy.
 */
interface AttachmentSubject extends RequestSubject
{
    public function scanStatus(): string;
}
