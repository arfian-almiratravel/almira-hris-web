<?php

namespace App\Domain\Attendance;

use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Tenant-local date/time rules for attendance (A06, AC-P05-1/7).
 *
 * Storage is always UTC; `work_date` is the tenant-local calendar date on
 * which the shift starts. Overnight shifts are supported: a clock at 01:00
 * belongs to the previous day's 22:00–06:00 shift.
 */
final class AttendanceCalendar
{
    public static function timezone(): string
    {
        return TenantContext::timezone();
    }

    public static function localNow(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function toUtc(string $localDateTime): CarbonImmutable
    {
        $value = trim($localDateTime);
        $value = str_replace(' ', 'T', $value);
        // Accept `datetime-local` values (`2026-12-12T08:00`) without seconds.
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00';
        }

        return CarbonImmutable::parse($value, self::timezone())->utc();
    }

    public static function toLocal(CarbonInterface|DateTimeInterface|string $utc): CarbonImmutable
    {
        if (is_string($utc)) {
            $utc = CarbonImmutable::parse($utc, 'UTC');
        }

        return CarbonImmutable::instance($utc)->setTimezone(self::timezone());
    }

    public static function localDate(CarbonInterface $utc): string
    {
        return self::toLocal($utc)->toDateString();
    }

    public static function localLabel(CarbonInterface|string|null $utc, string $format = 'd-m-Y H:i'): ?string
    {
        if ($utc === null || $utc === '') {
            return null;
        }

        return self::toLocal($utc)->format($format);
    }

    /**
     * @return array{start: string, end: string}
     */
    public static function monthBounds(string $period): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $period, self::timezone());

        return [
            'start' => $start->startOfMonth()->toDateString(),
            'end' => $start->endOfMonth()->toDateString(),
        ];
    }

    public static function periodForDate(string $date): string
    {
        return substr($date, 0, 7);
    }

    /**
     * Work date for a server-side clock event, taking an overnight schedule
     * from the previous day into account.
     */
    public static function workDateForClock(string $employeeId, CarbonInterface $atUtc): string
    {
        $local = self::toLocal($atUtc);
        $today = $local->toDateString();
        $previous = $local->subDay()->toDateString();

        $previousShift = self::shiftFor($employeeId, $previous);

        if ($previousShift instanceof Shift && $previousShift->spans_next_day) {
            $end = self::localTime($previousShift->end_time);

            if ($local->format('H:i:s') < $end) {
                return $previous;
            }
        }

        return $today;
    }

    public static function shiftFor(string $employeeId, string $workDate): ?Shift
    {
        $assignment = ScheduleAssignment::query()
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->whereIn('status', [ScheduleAssignment::STATUS_SCHEDULED, ScheduleAssignment::STATUS_CHANGED])
            ->with('shift')
            ->first();

        return $assignment instanceof ScheduleAssignment && $assignment->shift instanceof Shift
            ? $assignment->shift
            : null;
    }

    public static function shiftStartUtc(Shift $shift, string $workDate): CarbonImmutable
    {
        return CarbonImmutable::parse($workDate.' '.$shift->start_time, self::timezone())->utc();
    }

    public static function shiftEndUtc(Shift $shift, string $workDate): CarbonImmutable
    {
        $end = CarbonImmutable::parse($workDate.' '.$shift->end_time, self::timezone());

        if ($shift->spans_next_day || $shift->end_time <= $shift->start_time) {
            $end = $end->addDay();
        }

        return $end->utc();
    }

    /**
     * Interpret a local clock-out that is not after clock-in as the next day.
     */
    public static function resolveOvernight(CarbonImmutable $clockInUtc, CarbonImmutable $clockOutUtc): CarbonImmutable
    {
        if ($clockOutUtc->lessThanOrEqualTo($clockInUtc)) {
            return $clockOutUtc->addDay();
        }

        return $clockOutUtc;
    }

    public static function localTime(string $time): string
    {
        $value = substr(trim($time), 0, 8);

        if (strlen($value) === 5) {
            $value .= ':00';
        }

        return $value;
    }

    /**
     * Latest effective event per type for an employee/work date. Voided
     * originals are excluded; correction events supersede originals.
     *
     * @param  iterable<AttendanceEvent>  $events
     * @return array{clock_in: AttendanceEvent|null, clock_out: AttendanceEvent|null}
     */
    public static function latestEvents(iterable $events): array
    {
        $list = [];

        foreach ($events as $event) {
            $list[] = $event;
        }

        $resolved = [AttendanceEvent::TYPE_CLOCK_IN => null, AttendanceEvent::TYPE_CLOCK_OUT => null];

        foreach ($list as $event) {
            if (! in_array($event->event_type, [AttendanceEvent::TYPE_CLOCK_IN, AttendanceEvent::TYPE_CLOCK_OUT], true)) {
                continue;
            }

            $current = $resolved[$event->event_type];

            if (! $current instanceof AttendanceEvent
                || $event->created_at->greaterThan($current->created_at)
                || ($event->created_at->equalTo($current->created_at) && strcmp((string) $event->id, (string) $current->id) > 0)) {
                $resolved[$event->event_type] = $event;
            }
        }

        return [
            'clock_in' => $resolved[AttendanceEvent::TYPE_CLOCK_IN],
            'clock_out' => $resolved[AttendanceEvent::TYPE_CLOCK_OUT],
        ];
    }
}
