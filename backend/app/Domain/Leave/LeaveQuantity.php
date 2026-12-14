<?php

namespace App\Domain\Leave;

use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Exact decimal-day arithmetic for leave balances and quantities.
 *
 * Values are stored as DECIMAL(10,2). All math is done in hundredths (integer
 * minor units) so a balance can never drift because of binary floating point.
 */
final class LeaveQuantity
{
    public const SCALE = 100;

    public static function toMinor(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * self::SCALE;
        }

        if (is_float($value)) {
            return (int) round($value * self::SCALE);
        }

        $text = trim($value);

        if (preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $text, $matches) !== 1) {
            throw new InvalidArgumentException('Nilai kuantitas cuti tidak valid.');
        }

        $sign = $matches[1] === '-' ? -1 : 1;
        $whole = (int) $matches[2];
        $fraction = isset($matches[3]) ? (int) str_pad($matches[3], 2, '0') : 0;

        return $sign * (($whole * self::SCALE) + $fraction);
    }

    public static function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $absolute = abs($minor);
        $whole = intdiv($absolute, self::SCALE);
        $fraction = $absolute % self::SCALE;

        return sprintf('%s%d.%02d', $sign, $whole, $fraction);
    }

    public static function add(int $left, int $right): int
    {
        return $left + $right;
    }

    /**
     * Human label without trailing zeroes ("3", "1.5").
     */
    public static function human(int $minor): string
    {
        return rtrim(rtrim(self::fromMinor($minor), '0'), '.');
    }

    /**
     * Inclusive day count between two Y-m-d dates.
     */
    public static function daysInclusive(string $startDate, string $endDate): int
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $startDate);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endDate);

        if ($start === null || $end === null || $end->lessThan($start)) {
            throw new InvalidArgumentException('Rentang tanggal cuti tidak valid.');
        }

        return ((int) $start->diffInDays($end)) + 1;
    }

    /**
     * Server-side quantity in minor units; never trusts a client value.
     */
    public static function compute(
        string $durationType,
        string $startDate,
        string $endDate,
        ?string $startTime = null,
        ?string $endTime = null,
    ): int {
        $days = self::daysInclusive($startDate, $endDate);

        if ($durationType === LeaveRequest::DURATION_FULL_DAY) {
            return $days * self::SCALE;
        }

        if ($durationType === LeaveRequest::DURATION_HALF_DAY) {
            $wholeDays = max(0, $days - 1);

            return ($wholeDays * self::SCALE) + 50;
        }

        if ($durationType === LeaveRequest::DURATION_HOUR) {
            if ($startTime === null || $endTime === null) {
                throw new InvalidArgumentException('Durasi per jam memerlukan jam mulai dan selesai.');
            }

            $start = self::minutes($startTime);
            $end = self::minutes($endTime);

            if ($end <= $start) {
                throw new InvalidArgumentException('Jam selesai harus setelah jam mulai.');
            }

            $minutes = $end - $start;
            $minor = (int) round(($minutes * self::SCALE) / 480);

            if ($minor <= 0) {
                throw new InvalidArgumentException('Durasi cuti harus lebih dari nol.');
            }

            return $minor;
        }

        throw new InvalidArgumentException('Tipe durasi cuti tidak valid.');
    }

    public static function minutes(string $time): int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($time), $matches) !== 1) {
            throw new InvalidArgumentException('Format jam tidak valid.');
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    /**
     * Half-day session used for overlap comparison when times are not supplied.
     *
     * @return array{0: string, 1: string}
     */
    public static function halfDayWindow(?string $period): array
    {
        return $period === 'PM' ? ['13:00:00', '17:00:00'] : ['08:00:00', '12:00:00'];
    }
}
