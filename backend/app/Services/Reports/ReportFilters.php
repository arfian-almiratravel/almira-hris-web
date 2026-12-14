<?php

namespace App\Services\Reports;

/**
 * Canonical filter normalisation for fixed report exports (T15 contract §2.3/2.4).
 *
 * The hash identifies an equivalent export request so a duplicate click while a
 * job is queued/running replays the existing export instead of creating a new
 * job/file. Page/scroll parameters are deliberately excluded.
 */
final class ReportFilters
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function normalize(string $reportType, array $filters): array
    {
        $allowed = $reportType === 'leave'
            ? ['year', 'policy_id', 'status', 'org_unit_id', 'sort', 'direction', 'per_page']
            : ['date_from', 'date_to', 'org_unit_id', 'status', 'sort', 'direction', 'per_page'];

        $normalized = [];

        foreach ($allowed as $key) {
            $value = $filters[$key] ?? null;

            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }

            if ($key === 'per_page') {
                // Query strings deliver "25" while service-derived filters are
                // int 25; normalise to one canonical integer form so the same
                // request always hashes identically.
                $normalized[$key] = $value === null ? null : (int) $value;

                continue;
            }

            $normalized[$key] = $value;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function hash(string $reportType, array $filters): string
    {
        return hash('sha256', $reportType.'|'.json_encode(
            self::normalize($reportType, $filters),
            JSON_THROW_ON_ERROR,
        ));
    }
}
