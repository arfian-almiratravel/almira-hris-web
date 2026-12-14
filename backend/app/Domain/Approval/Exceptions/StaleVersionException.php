<?php

namespace App\Domain\Approval\Exceptions;

use App\Models\ApprovalInstance;

/**
 * `expected_version` does not match the locked instance version.
 */
final class StaleVersionException extends ApprovalException
{
    public function __construct(
        private readonly ApprovalInstance $instance,
        private readonly ?string $reloadHref = null,
    ) {
        parent::__construct('Pengajuan ini sudah berubah sejak halaman dimuat. Muat ulang sebelum memutuskan.');
    }

    public function instance(): ApprovalInstance
    {
        return $this->instance;
    }

    public function currentVersion(): int
    {
        return (int) $this->instance->version;
    }

    public function updatedAt(): string
    {
        return $this->instance->updated_at->toDateTimeString();
    }

    public function reloadHref(): ?string
    {
        return $this->reloadHref;
    }

    public function httpStatus(): int
    {
        return 409;
    }
}
