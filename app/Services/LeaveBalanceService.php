<?php

namespace App\Services;

use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Schema;

/**
 * Single place that moves an employee's leave counters when a request becomes
 * (or stops being) approved. Previously this logic lived only in
 * LeaveManageController::approveLeave, so the managing partner's final approval
 * of admin/HR leave never updated the balances.
 */
class LeaveBalanceService
{
    private const FIELDS = [
        'Casual Leave'    => 'casual_leave',
        'Sick Leave'      => 'sick_leave',
        'Emergency Leave' => 'emergency_leave',
        'Study Leave'     => 'study_leave',
        'Maternity Leave' => 'maternity_leave',
        'Paternity Leave' => 'paternity_leave',
        'Annual Leave'    => 'annual_leave',
        'Without Pay'     => 'without_pay_leave',
    ];

    public function duration(LeaveRequest $leave): int
    {
        return (int) ($leave->working_days_count
            ?: $leave->leave_from->diffInDays($leave->leave_to) + 1);
    }

    /** Add the request's days to the employee counters (call once, on approval). */
    public function apply(LeaveRequest $leave): void
    {
        $this->move($leave, +1);
    }

    /** Take the request's days back (call when an approved request is removed). */
    public function reverse(LeaveRequest $leave): void
    {
        $this->move($leave, -1);
    }

    private function move(LeaveRequest $leave, int $sign): void
    {
        $employee = $leave->employee;
        if (!$employee) {
            return;
        }

        $days  = $this->duration($leave) * $sign;
        $field = self::FIELDS[$leave->leave_type] ?? null;

        if ($field && Schema::hasColumn('employees', $field)) {
            $employee->$field = max(0, (int) $employee->$field + $days);
        }
        $employee->total_leave = max(0, (int) $employee->total_leave + $days);

        if ($leave->leave_type === 'Annual Leave') {
            $history = collect($employee->annual_leave_history ?? []);
            if ($sign > 0) {
                $history->push([
                    'leave_request_id' => $leave->id,
                    'days'             => $leave->working_days_count,
                    'date'             => now()->toDateString(),
                    'year'             => $employee->leave_year,
                ]);
            } else {
                $history = $history->reject(fn ($h) => ($h['leave_request_id'] ?? null) === $leave->id);
            }
            $employee->annual_leave_history = $history->values()->all();
        }

        $employee->save();

        if ($leave->leave_type === 'Annual Leave') {
            // runs counter is derived from approved requests, so recompute after the status is final
            $employee->annual_leave_runs_count = $employee->getAnnualLeaveRunsThisYear();
            $employee->save();
        }
    }
}
