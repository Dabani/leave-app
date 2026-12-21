<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class EmergencyDeductionCommandTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    public function test_command_deducts_pre_annual_emergency_days_for_newly_eligible_employees(): void
    {
        [, $matured] = $this->employeeUser('Audit', 'female', 13);
        $matured->update(['annual_leave' => 18, 'pre_annual_emergency_leave' => 3]);
        [, $young] = $this->employeeUser('Audit', 'female', 6);
        $young->update(['annual_leave' => 0, 'pre_annual_emergency_leave' => 2]);

        $this->artisan('leave:apply-emergency-deductions')->assertExitCode(0);

        $this->assertSame(15, $matured->fresh()->annual_leave);
        $this->assertTrue($matured->fresh()->emergency_deduction_applied);
        $this->assertFalse($young->fresh()->emergency_deduction_applied);
    }
}
