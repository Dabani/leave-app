<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class EmployeeEntitlementTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function tiers(): array
    {
        // months of service => [entitlement, max days per run]
        return [
            '6 months'  => [6,   0,  9],
            '11 months' => [11,  0,  9],
            '1 year'    => [12,  18, 9],
            '2 years'   => [30,  18, 9],
            '3 years'   => [37,  19, 10],
            '5 years'   => [66,  19, 10],
            '6 years'   => [73,  20, 10],
            '8 years'   => [100, 20, 10],
            '9 years'   => [110, 21, 11],
            '15 years'  => [190, 21, 11],
        ];
    }

    #[DataProvider('tiers')]
    public function test_entitlement_and_run_limit_follow_years_of_service(int $months, int $entitlement, int $maxRun): void
    {
        [, $employee] = $this->employeeUser('Audit', 'female', $months);

        $this->assertSame($entitlement, $employee->getAnnualLeaveEntitlement());
        $this->assertSame($maxRun, $employee->getMaxDaysPerRun());
    }

    public function test_eligibility_starts_at_twelve_months(): void
    {
        [, $young] = $this->employeeUser('Audit', 'male', 11);
        [, $senior] = $this->employeeUser('Audit', 'male', 12);

        $this->assertFalse($young->isEligibleForAnnualLeave());
        $this->assertTrue($senior->isEligibleForAnnualLeave());
    }

    public function test_casual_and_emergency_leave_are_deducted_from_the_annual_allowance(): void
    {
        [, $employee] = $this->employeeUser('Audit', 'female', 48); // entitlement 19
        $year = now()->year;
        LeaveRequest::factory()->for($employee)->approved()->type('Casual Leave')
            ->between("$year-03-02", "$year-03-04")->create();      // 3 days
        LeaveRequest::factory()->for($employee)->approved()->type('Emergency Leave')
            ->between("$year-04-06", "$year-04-07")->create();      // 2 days
        LeaveRequest::factory()->for($employee)->approved()->type('Annual Leave')
            ->between("$year-07-06", "$year-07-10")->create();      // 5 days

        $stats = $employee->fresh()->getAnnualLeaveStats();

        $this->assertSame(10, $stats['total_days_taken']);
        $this->assertSame(9, $stats['remaining_days']);
        $this->assertSame(1, $stats['annual_runs_count']);
    }

    public function test_pending_and_rejected_requests_do_not_consume_balance(): void
    {
        [, $employee] = $this->employeeUser('Audit', 'female', 48);
        $year = now()->year;
        LeaveRequest::factory()->for($employee)->type('Annual Leave')->between("$year-07-06", "$year-07-10")->create();
        LeaveRequest::factory()->for($employee)->rejected()->type('Annual Leave')->between("$year-08-03", "$year-08-07")->create();

        $this->assertSame(19, $employee->getRemainingAnnualLeave());
    }

    public function test_pre_annual_emergency_deduction_is_applied_once(): void
    {
        [, $employee] = $this->employeeUser('Audit', 'female', 13);
        $employee->update(['annual_leave' => 18, 'pre_annual_emergency_leave' => 4, 'emergency_deduction_applied' => false]);

        $employee->applyPreAnnualEmergencyDeduction();
        $employee->applyPreAnnualEmergencyDeduction();

        $this->assertSame(14, $employee->fresh()->annual_leave);
        $this->assertTrue($employee->fresh()->emergency_deduction_applied);
    }

    public function test_total_leaves_this_year_is_portable_sql(): void
    {
        [, $employee] = $this->employeeUser('Audit', 'female', 48);
        $year = now()->year;
        $employee->update(['leave_year' => $year]);
        LeaveRequest::factory()->for($employee)->approved()->between("$year-03-02", "$year-03-06")->create();

        $this->assertSame(5, $employee->fresh()->getTotalLeavesThisYear());
    }
}
