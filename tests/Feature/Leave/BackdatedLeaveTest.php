<?php

namespace Tests\Feature\Leave;

use App\Mail\LeaveRequestApproved;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class BackdatedLeaveTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Last weekday N days back (avoids weekends so working-day counts stay positive). */
    private function pastWeekday(int $daysBack): Carbon
    {
        $d = now()->subDays($daysBack)->startOfDay();
        while ($d->isWeekend()) {
            $d->subDay();
        }

        return $d;
    }

    public function test_employee_can_file_unplanned_leave_a_few_days_back_and_it_is_flagged(): void
    {
        [$user] = $this->employeeUser();
        $day = $this->pastWeekday(3);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Sick Leave', 'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(),
            'reason' => 'I was too ill to file this earlier',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $leave = LeaveRequest::firstOrFail();
        $this->assertTrue($leave->is_backdated);
        $this->assertSame('I was too ill to file this earlier', $leave->backdate_reason);
    }

    public function test_backdated_leave_needs_a_reason(): void
    {
        [$user] = $this->employeeUser();
        $day = $this->pastWeekday(3);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Emergency Leave', 'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(), 'reason' => 'short',
        ]))->assertSessionHasErrors('leave_validation');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_employee_cannot_go_further_back_than_the_configured_limit(): void
    {
        [$user] = $this->employeeUser();
        $day = $this->pastWeekday(config('leave.backdate_max_days') + 5);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Sick Leave', 'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(),
            'reason' => 'Forgot to file it at the time',
        ]))->assertSessionHasErrors('leave_validation');
    }

    public function test_planned_leave_types_cannot_be_backdated_by_the_employee(): void
    {
        [$user] = $this->employeeUser();
        $day = $this->pastWeekday(3);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Annual Leave', 'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(),
            'reason' => 'I forgot to apply for this',
        ]))->assertSessionHasErrors('leave_validation');
    }

    public function test_future_leave_is_not_flagged(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->post('/leave-request', $this->payload())->assertSessionHasNoErrors();
        $this->assertFalse(LeaveRequest::first()->is_backdated);
    }

    public function test_overlapping_requests_are_rejected_server_side(): void
    {
        [$user, $employee] = $this->employeeUser();
        $from = $this->monday(3);
        LeaveRequest::factory()->for($employee)->between($from->toDateString(), $from->copy()->addDays(2)->toDateString())->create();

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_from' => $from->copy()->addDay()->toDateString(),
            'leave_to'   => $from->copy()->addDays(4)->toDateString(),
        ]))->assertSessionHasErrors('leave_validation');
        $this->assertDatabaseCount('leave_requests', 1);

        // a rejected request does not block the dates
        LeaveRequest::query()->update(['status' => 'Rejected']);
        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_from' => $from->toDateString(), 'leave_to' => $from->copy()->addDay()->toDateString(),
        ]))->assertSessionHasNoErrors();
    }

    public function test_editing_a_request_does_not_collide_with_itself(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload([
            'leave_from' => $leave->leave_from->toDateString(),
            'leave_to'   => $leave->leave_to->copy()->subDay()->toDateString(),
        ]))->assertSessionHasNoErrors();
    }

    // ---------------------------------------------------------------- HR on behalf

    public function test_hr_records_an_approved_past_absence_for_an_employee(): void
    {
        $hr = $this->hr();
        [, $employee] = $this->employeeUser();
        $day = $this->pastWeekday(40);

        $this->actingAs($hr)->get('/admin/leave/record')->assertOk();
        $this->actingAs($hr)->post('/admin/leave/record', [
            'employee_id' => $employee->id, 'leave_type' => 'Sick Leave',
            'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(),
            'reason' => 'Hospitalised, certificate to follow', 'approve' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.manage-leave'));

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame('Approved', $leave->status);
        $this->assertTrue($leave->is_backdated);
        $this->assertSame($hr->id, $leave->recorded_by);
        $this->assertSame(1, $employee->fresh()->total_leave);
        Mail::assertSent(LeaveRequestApproved::class);
        $this->actingAs($hr)->get("/leave-request/{$leave->id}")->assertOk()->assertSee('Backdated')->assertSee('Recorded by');
    }

    public function test_hr_can_record_as_pending_and_it_follows_the_normal_chain(): void
    {
        $hr = $this->hr();
        [, $employee] = $this->employeeUser();
        $day = $this->pastWeekday(10);

        $this->actingAs($hr)->post('/admin/leave/record', [
            'employee_id' => $employee->id, 'leave_type' => 'Casual Leave',
            'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(),
            'reason' => 'Employee was absent, entering now',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Pending', LeaveRequest::first()->status);
        $this->assertSame(0, $employee->fresh()->total_leave);
    }

    public function test_hr_recording_still_respects_entitlement_overlap_and_limits(): void
    {
        $hr = $this->hr();
        [, $young] = $this->employeeUser('Audit', 'female', 6);
        $day = $this->pastWeekday(10);
        $base = ['leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(), 'reason' => 'Entering a past absence'];

        // annual leave needs 12 months of service
        $this->actingAs($hr)->post('/admin/leave/record', $base + ['employee_id' => $young->id, 'leave_type' => 'Annual Leave'])
            ->assertSessionHasErrors('leave_validation');

        // too far back
        $far = $this->pastWeekday(config('leave.backdate_hr_max_days') + 10);
        $this->actingAs($hr)->post('/admin/leave/record', [
            'employee_id' => $young->id, 'leave_type' => 'Casual Leave',
            'leave_from' => $far->toDateString(), 'leave_to' => $far->toDateString(), 'reason' => 'Entering a past absence',
        ])->assertSessionHasErrors('leave_validation');

        // overlap
        LeaveRequest::factory()->for($young)->between($day->toDateString(), $day->toDateString())->create();
        $this->actingAs($hr)->post('/admin/leave/record', $base + ['employee_id' => $young->id, 'leave_type' => 'Casual Leave'])
            ->assertSessionHasErrors('leave_validation');
    }

    public function test_hr_cannot_record_leave_for_themselves_and_others_cannot_use_the_form(): void
    {
        $hr = $this->hr();
        $day = $this->pastWeekday(5);
        $this->actingAs($hr)->post('/admin/leave/record', [
            'employee_id' => $hr->employee->id, 'leave_type' => 'Casual Leave',
            'leave_from' => $day->toDateString(), 'leave_to' => $day->toDateString(), 'reason' => 'Entering a past absence',
        ])->assertSessionHasErrors('employee_id');

        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/admin/leave/record')->assertRedirect('/dashboard');
        $this->actingAs($this->hod('Audit'))->post('/admin/leave/record', [])->assertRedirect('/dashboard');
        $this->actingAs($this->admin())->get('/admin/leave/record')->assertOk();
    }
}
