<?php

namespace Tests\Unit;

use App\Services\LeaveValidationService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LeaveValidationServiceTest extends TestCase
{
    private LeaveValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LeaveValidationService();
    }

    public function test_working_days_skip_weekends(): void
    {
        // Mon 2 Mar 2026 .. Sun 8 Mar 2026
        $this->assertSame(5, $this->service->calculateWorkingDays(Carbon::parse('2026-03-02'), Carbon::parse('2026-03-08')));
        // Saturday only
        $this->assertSame(0, $this->service->calculateWorkingDays(Carbon::parse('2026-03-07'), Carbon::parse('2026-03-07')));
        // single Friday
        $this->assertSame(1, $this->service->calculateWorkingDays(Carbon::parse('2026-03-06'), Carbon::parse('2026-03-06')));
    }

    public function test_recommended_period_is_july_to_september(): void
    {
        $this->assertTrue($this->service->isWithinRecommendedPeriod(Carbon::parse('2026-07-01'), Carbon::parse('2026-07-03')));
        $this->assertTrue($this->service->isWithinRecommendedPeriod(Carbon::parse('2026-09-28'), Carbon::parse('2026-10-02')));
        $this->assertTrue($this->service->isWithinRecommendedPeriod(Carbon::parse('2026-06-29'), Carbon::parse('2026-10-05')));
        $this->assertFalse($this->service->isWithinRecommendedPeriod(Carbon::parse('2026-03-02'), Carbon::parse('2026-03-06')));
    }

    public function test_auto_conversion_rules(): void
    {
        $this->assertSame('Without Pay', $this->service->autoConvertLeaveType('Casual Leave', 31));
        $this->assertSame('Casual Leave', $this->service->autoConvertLeaveType('Casual Leave', 30));
        $this->assertSame('Maternity Leave', $this->service->autoConvertLeaveType('Maternity Leave', 98));
    }
}
