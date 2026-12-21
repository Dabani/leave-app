<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\Carbon;

/**
 * Date-window rules that sit around the per-type entitlement rules of
 * LeaveValidationService: backdating limits and overlapping requests.
 */
class LeaveWindowService
{
    /** Types an employee may file after the fact (unplanned absences). Planned leave cannot be backdated. */
    public const EMPLOYEE_BACKDATABLE = ['Sick Leave', 'Emergency Leave', 'Casual Leave', 'Without Pay'];

    public function isBackdated(Carbon $from): bool
    {
        return $from->copy()->startOfDay()->lt(today());
    }

    /**
     * @param bool $byHr HR/admin recording on behalf of an employee (wider limit, any leave type)
     * @return string[] error messages
     */
    public function backdatingErrors(string $leaveType, Carbon $from, ?string $reason, bool $byHr = false): array
    {
        if (!$this->isBackdated($from)) {
            return [];
        }

        $errors = [];
        $daysBack = (int) $from->copy()->startOfDay()->diffInDays(today());
        $limit = $byHr ? config('leave.backdate_hr_max_days') : config('leave.backdate_max_days');

        if ($daysBack > $limit) {
            $errors[] = $byHr
                ? "Leave cannot be recorded more than {$limit} days in the past."
                : "Leave can only be filed up to {$limit} days after the fact. Please ask HR to record it for you.";
        }

        if (!$byHr && !in_array($leaveType, self::EMPLOYEE_BACKDATABLE, true)) {
            $errors[] = "{$leaveType} must be planned in advance and cannot start in the past. Please contact HR.";
        }

        if (mb_strlen(trim((string) $reason)) < 10) {
            $errors[] = 'A reason of at least 10 characters is required when the leave starts in the past.';
        }

        return $errors;
    }

    /** Overlap with the employee's own pending/approved requests. */
    public function overlapErrors(Employee $employee, Carbon $from, Carbon $to, ?int $ignoreLeaveId = null): array
    {
        $clash = LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
            ->when($ignoreLeaveId, fn ($q) => $q->where('id', '!=', $ignoreLeaveId))
            ->whereDate('leave_from', '<=', $to->toDateString())
            ->whereDate('leave_to', '>=', $from->toDateString())
            ->first();

        if (!$clash) {
            return [];
        }

        return ["These dates overlap an existing {$clash->status} {$clash->leave_type} request ("
            . $clash->leave_from->format('d M Y') . ' – ' . $clash->leave_to->format('d M Y') . ').'];
    }
}
