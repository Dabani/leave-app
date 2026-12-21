<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class SoftDeleteTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_hard_delete_is_prohibited(): void
    {
        [, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->expectException(\LogicException::class);
        $leave->forceDelete();
    }

    public function test_employee_cancelling_a_pending_request_soft_deletes_it(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->delete("/leave-request/{$leave->id}")->assertSessionHas('success');

        $this->assertSoftDeleted('leave_requests', ['id' => $leave->id]);
        $this->assertSame($user->id, LeaveRequest::withTrashed()->find($leave->id)->deleted_by);
    }

    public function test_employee_cannot_delete_an_approved_request(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->approved()->create();

        $this->actingAs($user)->delete("/leave-request/{$leave->id}")->assertForbidden();
        $this->assertNotSoftDeleted('leave_requests', ['id' => $leave->id]);
    }

    public function test_reason_is_mandatory(): void
    {
        [, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($this->hr())->post("/leave-requests/{$leave->id}/archive", ['reason' => 'x'])
            ->assertSessionHasErrors('reason');
        $this->assertNotSoftDeleted('leave_requests', ['id' => $leave->id]);
    }

    public function test_deleting_an_approved_request_gives_the_days_back_and_restoring_takes_them_again(): void
    {
        $hr = $this->hr();
        [, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create(); // 3 working days
        $this->actingAs($hr)->post("/admin/approve-leave/{$leave->id}");
        $this->assertSame(3, $employee->fresh()->total_leave);

        $this->actingAs($hr)->post("/leave-requests/{$leave->id}/archive", ['reason' => 'Filed with wrong dates'])
            ->assertSessionHas('success');
        $this->assertSame(0, $employee->fresh()->total_leave);
        $this->assertSame(0, $employee->fresh()->casual_leave);
        $this->assertSoftDeleted('leave_requests', ['id' => $leave->id]);

        $this->actingAs($hr)->post("/admin/leave-archive/{$leave->id}/restore")->assertSessionHas('success');
        $this->assertSame(3, $employee->fresh()->total_leave);
        $this->assertNull($leave->fresh()->deleted_by);
    }

    public function test_deleted_requests_disappear_from_lists_and_balances(): void
    {
        [$user, $employee] = $this->employeeUser();
        $year = now()->year;
        $leave = LeaveRequest::factory()->for($employee)->approved()->between("$year-03-02", "$year-03-04")->create();
        $this->assertSame(16, $employee->getRemainingAnnualLeave());

        $this->actingAs($this->admin())->post("/leave-requests/{$leave->id}/archive", ['reason' => 'Duplicate entry']);

        $this->assertSame(19, $employee->fresh()->getRemainingAnnualLeave());
        $this->assertCount(0, $employee->leaveRequests);
        $this->actingAs($user)->get('/leave-history')->assertOk();
    }

    public function test_authority_levels(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->approved()->create();
        $payload = ['reason' => 'Wrong application'];

        // other department HOD / the employee / another employee: no
        $this->actingAs($this->hod('BSO'))->post("/leave-requests/{$leave->id}/archive", $payload)->assertForbidden();
        $this->actingAs($user)->post("/leave-requests/{$leave->id}/archive", $payload)->assertForbidden();
        [$other] = $this->employeeUser('Audit');
        $this->actingAs($other)->post("/leave-requests/{$leave->id}/archive", $payload)->assertForbidden();
        // the MP does not handle regular employees
        $this->actingAs($this->managingPartner())->post("/leave-requests/{$leave->id}/archive", $payload)->assertForbidden();

        // own-department HOD may
        $this->actingAs($this->hod('Audit'))->post("/leave-requests/{$leave->id}/archive", $payload)->assertSessionHas('success');
        $this->assertSoftDeleted('leave_requests', ['id' => $leave->id]);
    }

    public function test_hod_and_mp_levels(): void
    {
        $hod = $this->hod('Audit');
        $hodLeave = LeaveRequest::factory()->for($hod->employee)->create();
        $payload = ['reason' => 'Wrong application'];

        // an HOD cannot delete another HOD's / their own approved application
        $this->actingAs($this->hod('Audit'))->post("/leave-requests/{$hodLeave->id}/archive", $payload)->assertForbidden();
        $this->actingAs($this->managingPartner())->post("/leave-requests/{$hodLeave->id}/archive", $payload)->assertSessionHas('success');
        $this->assertSoftDeleted('leave_requests', ['id' => $hodLeave->id]);
    }

    public function test_only_staff_see_and_restore_the_deleted_list(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();
        $this->actingAs($this->hr())->post("/leave-requests/{$leave->id}/archive", ['reason' => 'Wrong application']);

        $this->actingAs($this->hr())->get('/admin/leave-archive')->assertOk()->assertSee('Wrong application');
        $this->actingAs($this->admin())->get('/admin/leave-archive')->assertOk();
        $this->actingAs($user)->get('/admin/leave-archive')->assertRedirect('/dashboard');
        $this->actingAs($this->hod('Audit'))->post("/admin/leave-archive/{$leave->id}/restore")->assertRedirect('/dashboard');
    }

    public function test_managing_partner_final_approval_updates_balances(): void
    {
        $admin = $this->admin();
        $leave = LeaveRequest::factory()->for($admin->employee)->create();

        $this->actingAs($this->managingPartner())->post("/assessor/mp-review/{$leave->id}/approve-final");

        $this->assertSame(3, $admin->employee->fresh()->total_leave);
    }
}
