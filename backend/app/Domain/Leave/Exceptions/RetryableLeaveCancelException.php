<?php

namespace App\Domain\Leave\Exceptions;

use RuntimeException;

/**
 * Internal signal: the cancel transaction raced with submit creating the
 * approval instance after the pre-lock check. The transaction is rolled back
 * and retried so the next attempt locks the instance before the request.
 */
final class RetryableLeaveCancelException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Retry leave cancel with a fresh lock order.');
    }
}
