<?php

namespace App\Domain\Employee;

use App\Models\Grade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use App\Models\TenantContext;
use Illuminate\Validation\Rule;

/**
 * Validation contract for organization masters (contract §3.9).
 */
final class MasterRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $master, ?string $ignoreRecordId = null): array
    {
        $nameMax = $master === OrganizationService::ORG_UNITS || $master === OrganizationService::JOB_POSITIONS
            ? 150
            : 100;

        $rules = [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:'.WizardRules::MASTER_CODE_PATTERN,
                self::uniqueCodeRule($master, $ignoreRecordId),
            ],
            'name' => ['required', 'string', 'max:'.$nameMax],
        ];

        if ($master === OrganizationService::ORG_UNITS) {
            $rules['type'] = ['required', Rule::in(['branch', 'department', 'division', 'team'])];
            $rules['parent_id'] = ['nullable', 'string', 'size:26'];
            $rules['effective_from'] = ['required', 'date'];
            $rules['effective_to'] = ['nullable', 'date', 'after:effective_from'];
        }

        if ($master === OrganizationService::JOB_LEVELS) {
            $rules['rank'] = ['nullable', 'integer', 'min:0', 'max:999'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'code.required' => 'Kode wajib diisi.',
            'code.max' => 'Kode maksimal 30 karakter.',
            'code.regex' => 'Kode hanya boleh huruf besar, angka, titik, garis bawah, atau tanda hubung.',
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama terlalu panjang.',
            'type.required' => 'Tipe unit wajib dipilih.',
            'type.in' => 'Tipe unit tidak valid.',
            'parent_id.size' => 'Induk tidak valid.',
            'effective_from.required' => 'Tanggal efektif wajib diisi.',
            'effective_from.date' => 'Tanggal efektif tidak valid.',
            'effective_to.after' => 'Tanggal akhir harus setelah tanggal mulai.',
            'rank.integer' => 'Rank harus berupa bilangan bulat.',
            'rank.min' => 'Rank minimal 0.',
            'rank.max' => 'Rank maksimal 999.',
            'archive_reason.required' => 'Alasan arsip wajib diisi.',
            'archive_reason.max' => 'Alasan arsip maksimal 200 karakter.',
            'archive_confirm.accepted' => 'Konfirmasi arsip wajib dicentang.',
        ];
    }

    public static function uniqueCodeRule(string $master, ?string $ignoreRecordId): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($master, $ignoreRecordId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $tenantId = TenantContext::tenantId();

            if ($tenantId === null) {
                $fail('Kode sudah digunakan di tenant ini.');

                return;
            }

            $model = match ($master) {
                OrganizationService::ORG_UNITS => OrgUnit::class,
                OrganizationService::JOB_POSITIONS => JobPosition::class,
                OrganizationService::JOB_LEVELS => JobLevel::class,
                OrganizationService::GRADES => Grade::class,
                default => null,
            };

            if ($model === null) {
                $fail('Kode sudah digunakan di tenant ini.');

                return;
            }

            $query = $model::query()
                ->where('tenant_id', $tenantId)
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($value)]);

            if ($ignoreRecordId !== null) {
                $query->whereKeyNot($ignoreRecordId);
            }

            if ($query->exists()) {
                $fail('Kode sudah digunakan di tenant ini.');
            }
        };
    }
}
