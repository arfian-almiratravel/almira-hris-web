<?php

namespace App\Domain\Attendance;

use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\TenantContext;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * CSV attendance import (AC-P05-3). Backend-only; there is no T13-FE import UI.
 *
 * Required columns: `employee_number,event_type,occurred_at,external_id`.
 * `work_date` and `source_ip` are optional. Each row is validated and written
 * independently; invalid rows are returned without aborting valid rows.
 * Re-importing the same `external_id` is idempotent.
 */
final class AttendanceImportService
{
    public function __construct(private readonly ClockService $clock) {}

    /**
     * @return array{imported:int,replayed:int,invalid:list<array{line:int,message:string}>}
     */
    public function import(string $csv, Membership $actor): array
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new InvalidArgumentException('Tidak dapat membaca berkas CSV.');
        }

        fwrite($handle, $csv);
        rewind($handle);

        try {
            $header = fgetcsv($handle);

            if ($header === false) {
                throw new InvalidArgumentException('CSV kosong.');
            }

            $columns = array_map(static fn (mixed $value): string => trim((string) $value), $header);

            $required = ['employee_number', 'event_type', 'occurred_at', 'external_id'];

            foreach ($required as $column) {
                if (! in_array($column, $columns, true)) {
                    throw new InvalidArgumentException("Kolom wajib tidak ditemukan: {$column}.");
                }
            }

            $imported = 0;
            $replayed = 0;
            $invalid = [];
            $line = 1;

            while (($row = fgetcsv($handle)) !== false) {
                $line++;

                if ($row === [null]) {
                    continue;
                }

                $values = [];

                foreach ($columns as $index => $column) {
                    $values[$column] = trim((string) ($row[$index] ?? ''));
                }

                try {
                    $employee = Employee::query()
                        ->where('employee_number', $values['employee_number'])
                        ->first();

                    if (! $employee instanceof Employee) {
                        throw new InvalidArgumentException('Nomor karyawan tidak ditemukan pada tenant ini.');
                    }

                    if (! in_array($values['event_type'], [AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT], true)) {
                        throw new InvalidArgumentException('event_type harus clock_in atau clock_out.');
                    }

                    if ($values['occurred_at'] === '') {
                        throw new InvalidArgumentException('occurred_at wajib diisi.');
                    }

                    if ($values['external_id'] === '') {
                        throw new InvalidArgumentException('external_id wajib diisi.');
                    }

                    CarbonImmutable::parse(str_replace(' ', 'T', $values['occurred_at']), AttendanceCalendar::timezone());

                    $workDate = $values['work_date'] ?? '';

                    if ($workDate !== '') {
                        try {
                            $parsedWorkDate = CarbonImmutable::createFromFormat('!Y-m-d', $workDate);
                        } catch (Throwable) {
                            $parsedWorkDate = null;
                        }

                        if (! $parsedWorkDate instanceof CarbonImmutable || $parsedWorkDate->format('Y-m-d') !== $workDate) {
                            throw new InvalidArgumentException('work_date tidak valid (format YYYY-MM-DD).');
                        }
                    }

                    $existing = AttendanceEvent::query()
                        ->forTenant((string) TenantContext::tenantId())
                        ->where('external_id', $values['external_id'])
                        ->exists();

                    $this->clock->recordManual(
                        employee: $employee,
                        actor: $actor,
                        eventType: $values['event_type'],
                        occurredAt: str_replace(' ', 'T', $values['occurred_at']),
                        workDate: $workDate !== '' ? $workDate : null,
                        externalId: $values['external_id'],
                        source: AttendanceEvent::SOURCE_IMPORT,
                        ipAddress: ($values['source_ip'] ?? '') !== '' ? $values['source_ip'] : null,
                    );

                    if ($existing) {
                        $replayed++;
                    } else {
                        $imported++;
                    }
                } catch (Throwable $exception) {
                    $invalid[] = [
                        'line' => $line,
                        'message' => $exception->getMessage(),
                    ];
                }
            }

            return [
                'imported' => $imported,
                'replayed' => $replayed,
                'invalid' => $invalid,
            ];
        } finally {
            fclose($handle);
        }
    }
}
