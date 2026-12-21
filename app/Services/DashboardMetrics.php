<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * All numbers shown on the dashboards. Computed in PHP/Eloquent (no vendor specific SQL)
 * and scoped: HR/admin and the managing partner see the company, an HOD only their department.
 */
class DashboardMetrics
{
    /** @return array<string, mixed> */
    public function forUser(?User $user): array
    {
        $department = $user?->isAssessor() ? $user->heads_department : null;
        $scope = fn ($q) => $department
            ? $q->whereHas('employee', fn ($e) => $e->where('department', $department))
            : $q;

        $today = today();
        $year  = $today->year;

        $approvedThisYear = $scope(LeaveRequest::query())
            ->with('employee.user')
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereYear('leave_from', $year)
            ->get();

        $current = $scope(LeaveRequest::query())
            ->with('employee.user')
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('leave_from', '<=', $today)
            ->whereDate('leave_to', '>=', $today)
            ->get();

        $upcoming = $scope(LeaveRequest::query())
            ->with('employee.user')
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('leave_from', '>', $today)
            ->whereDate('leave_from', '<=', $today->copy()->addDays(14))
            ->orderBy('leave_from')
            ->limit(8)
            ->get();

        $pending = $scope(LeaveRequest::query())->where('status', LeaveRequest::STATUS_PENDING);

        return [
            'kpis' => [
                'pending'              => (clone $pending)->count(),
                'on_leave_today'       => $current->count(),
                'approved_this_month'  => $approvedThisYear->filter(fn ($l) => $l->leave_from->month === $today->month)->count(),
                'backdated_pending'    => (clone $pending)->where('is_backdated', true)->count(),
                'certificates_pending' => $scope(LeaveRequest::query())
                    ->where('leave_type', 'Sick Leave')
                    ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
                    ->where(fn ($q) => $q->whereNull('medical_certificate')->orWhere('medical_certificate', ''))
                    ->count(),
            ],
            'on_leave_today' => $current,
            'upcoming'       => $upcoming,
            'by_type'        => $this->byType($approvedThisYear),
            'monthly'        => $this->monthly($approvedThisYear, $year),
            'oldest_pending' => (clone $pending)->with('employee.user')->oldest()->limit(6)->get(),
            'scope_label'    => $department ? "{$department} department" : 'Company',
        ];
    }

    /** Extra company-wide figures for HR / admin. */
    public function forStaff(): array
    {
        $data = $this->forUser(null);

        $data['kpis']['pending_employees'] = User::whereDoesntHave('employee')->whereNotIn('role', ['admin', 'hr'])->count();
        $data['kpis']['deleted'] = LeaveRequest::onlyTrashed()->count();
        $data['by_department'] = $this->byDepartment();

        return $data;
    }

    /** @return Collection<string,int> days taken by leave type this year, biggest first */
    private function byType(Collection $approved): Collection
    {
        return $approved->groupBy('leave_type')
            ->map(fn ($g) => (int) $g->sum(fn ($l) => $l->working_days_count ?: 1))
            ->sortDesc();
    }

    /** @return array<int, array{label:string, value:int}> 12 months of approved requests */
    private function monthly(Collection $approved, int $year): array
    {
        $out = [];
        foreach (range(1, 12) as $m) {
            $out[] = [
                'label' => Carbon::create($year, $m, 1)->format('M'),
                'value' => $approved->filter(fn ($l) => $l->leave_from->month === $m)->count(),
            ];
        }

        return $out;
    }

    /** @return Collection<int, array{department:string, employees:int, away:int, days:int}> */
    private function byDepartment(): Collection
    {
        $today = today();
        $employees = Employee::where('status', 'active')->get(['id', 'department']);
        $approved = LeaveRequest::where('status', LeaveRequest::STATUS_APPROVED)
            ->whereYear('leave_from', $today->year)->get();

        return $employees->groupBy(fn ($e) => $e->department ?: 'Unassigned')->map(function ($group, $department) use ($approved, $today) {
            $ids  = $group->pluck('id');
            $mine = $approved->whereIn('employee_id', $ids);

            return [
                'department' => $department,
                'employees'  => $group->count(),
                'away'       => $mine->filter(fn ($l) => $l->leave_from->lte($today) && $l->leave_to->gte($today))->count(),
                'days'       => (int) $mine->sum(fn ($l) => $l->working_days_count ?: 1),
            ];
        })->sortByDesc('days')->values();
    }
}
