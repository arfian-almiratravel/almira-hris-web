<?php

namespace App\Models\Concerns;

/**
 * A tenant resource that belongs to one employee (attendance, leave, etc.).
 */
interface EmployeeScoped extends TenantResource
{
    public function employeeId(): ?string;
}
