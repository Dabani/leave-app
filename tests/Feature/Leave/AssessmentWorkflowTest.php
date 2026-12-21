<?php

namespace Tests\Feature\Leave;

use App\Mail\LeaveAssessmentRejected;
use App\Mail\LeaveRequestApproved;
use App\Mail\LeaveRequestRejected;
use App\Models\LeaveComment;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class AssessmentWorkflowTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    // ---------------------------------------------------------------- HOD

    public function test_hod_approves_a_request_from_their_own_department(): void
    {
        $hod = $this->hod('Audit');
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($hod)->post("/assessor/assess/{$leave->id}/approve", ['comment' => 'Fine by me'])
            ->assertSessionHas('success');

        $leave->refresh();
        $this->assertSame('assessed_approved', $leave->assessment_status);
        $this->assertSame($hod->id, $leave->assessed_by);
        $this->assertSame('Pending', $leave->status, 'HOD approval is not final: Admin still decides');
        $this->assertSame(1, LeaveComment::where('leave_request_id', $leave->id)->count());
    }

    public function test_hod_cannot_assess_another_department(): void
    {
        $hod = $this->hod('BSO');
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($hod)->post("/assessor/assess/{$leave->id}/approve")->assertForbidden();
        $this->actingAs($hod)->post("/assessor/assess/{$leave->id}/reject", ['comment' => 'No way, not allowed'])->assertForbidden();
        $this->assertNull($leave->fresh()->assessment_status);
    }

    public function test_hod_rejection_requires_a_reason_and_notifies_the_employee(): void
    {
        $hod = $this->hod('Audit');
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($hod)->post("/assessor/assess/{$leave->id}/reject", ['comment' => 'short'])
            ->assertSessionHasErrors('comment');

        $this->actingAs($hod)->post("/assessor/assess/{$leave->id}/reject", [
            'comment' => 'We are in the middle of the audit season',
            'suggestion' => 'Please move it to July',
        ])->assertSessionHas('success');

        $this->assertSame('Rejected', $leave->fresh()->status);
        $this->assertSame('assessed_rejected', $leave->fresh()->assessment_status);
        $this->assertTrue(LeaveComment::where('type', 'rejection_notice')->exists());
        Mail::assertSent(LeaveAssessmentRejected::class);
    }

    public function test_regular_employee_cannot_use_assessor_endpoints(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->post("/assessor/assess/{$leave->id}/approve")->assertForbidden();
        $this->actingAs($user)->get('/assessor/dashboard')->assertForbidden();
    }

    // ---------------------------------------------------------------- Managing partner

    public function test_managing_partner_reviews_hod_applications_only(): void
    {
        $mp = $this->managingPartner();
        $hod = $this->hod('Audit');
        $leave = LeaveRequest::factory()->for($hod->employee)->create();

        $this->actingAs($mp)->post("/assessor/mp-review/{$leave->id}/approve", ['comment' => 'ok'])
            ->assertSessionHas('success');
        $leave->refresh();
        $this->assertSame('mp_approved', $leave->mp_status);
        $this->assertSame('assessed_approved', $leave->assessment_status);
        $this->assertSame('Pending', $leave->status);

        [, $employee] = $this->employeeUser('Audit');
        $regular = LeaveRequest::factory()->for($employee)->create();
        $this->actingAs($mp)->post("/assessor/mp-review/{$regular->id}/approve")->assertForbidden();
    }

    public function test_managing_partner_rejects_an_hod_application(): void
    {
        $mp = $this->managingPartner();
        $hod = $this->hod('Audit');
        $leave = LeaveRequest::factory()->for($hod->employee)->create();

        $this->actingAs($mp)->post("/assessor/mp-review/{$leave->id}/reject", ['comment' => 'Not during the audit peak'])
            ->assertSessionHas('success');

        $this->assertSame('Rejected', $leave->fresh()->status);
        $this->assertSame('mp_rejected', $leave->fresh()->mp_status);
        Mail::assertSent(LeaveAssessmentRejected::class);
    }

    public function test_managing_partner_final_approval_of_admin_leave(): void
    {
        $mp = $this->managingPartner();
        $admin = $this->admin();
        $leave = LeaveRequest::factory()->for($admin->employee)->create();

        $this->actingAs($mp)->post("/assessor/mp-review/{$leave->id}/approve-final")->assertSessionHas('success');

        $this->assertSame('Approved', $leave->fresh()->status);
        Mail::assertSent(LeaveRequestApproved::class);
    }

    public function test_only_the_managing_partner_may_use_mp_endpoints(): void
    {
        $hod = $this->hod('Audit');
        $other = $this->hod('BSO');
        $leave = LeaveRequest::factory()->for($other->employee)->create();

        $this->actingAs($hod)->post("/assessor/mp-review/{$leave->id}/approve")->assertForbidden();
    }

    // ---------------------------------------------------------------- Admin

    public function test_admin_approval_updates_balances_exactly_once(): void
    {
        $admin = $this->admin();
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create(); // Mon-Wed = 3 working days

        $this->actingAs($admin)->post("/admin/approve-leave/{$leave->id}")->assertSessionHas('success');
        $this->assertSame('Approved', $leave->fresh()->status);
        $this->assertSame(3, $employee->fresh()->casual_leave);
        $this->assertSame(3, $employee->fresh()->total_leave);

        // second click / replayed request must not double-deduct
        $this->actingAs($admin)->post("/admin/approve-leave/{$leave->id}")->assertSessionHas('error');
        $this->assertSame(3, $employee->fresh()->total_leave);
        Mail::assertSent(LeaveRequestApproved::class, 1);
    }

    public function test_admin_rejection_needs_a_comment_and_notifies(): void
    {
        $admin = $this->admin();
        $hod = $this->hod('Audit');
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->assessedApproved()->create(['assessed_by' => $hod->id]);

        $this->actingAs($admin)->post("/admin/reject-leave/{$leave->id}", ['comment' => 'xx'])->assertSessionHasErrors('comment');
        $this->actingAs($admin)->post("/admin/reject-leave/{$leave->id}", ['comment' => 'Budget freeze applies'])
            ->assertSessionHas('success');

        $this->assertSame('Rejected', $leave->fresh()->status);
        Mail::assertSent(LeaveRequestRejected::class);
        Mail::assertSent(\App\Mail\LeaveAdminNotification::class); // assessor is informed (class was not imported => 500 before)
    }

    public function test_rejected_request_can_be_restored_to_pending(): void
    {
        $admin = $this->admin();
        [, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->rejected()->create();

        $this->actingAs($admin)->post("/admin/restore-leave/{$leave->id}")->assertSessionHas('success');
        $this->assertSame('Pending', $leave->fresh()->status);

        $this->actingAs($admin)->post("/admin/restore-leave/{$leave->id}")->assertSessionHas('error');
    }

    public function test_admin_endpoints_are_closed_to_other_roles(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->post("/admin/approve-leave/{$leave->id}")->assertRedirect('/dashboard');
        $this->actingAs($this->hod('Audit'))->post("/admin/approve-leave/{$leave->id}")->assertRedirect('/dashboard');
        $this->assertSame('Pending', $leave->fresh()->status);
    }

    // ---------------------------------------------------------------- Comments

    public function test_comment_authorisation_goes_through_the_policy(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->post("/leave-request/{$leave->id}/comment", ['comment' => 'Any update?'])->assertSessionHas('success');
        $this->actingAs($this->hod('Audit'))->post("/leave-request/{$leave->id}/comment", ['comment' => 'Looking'])->assertSessionHas('success');
        $this->actingAs($this->hod('BSO'))->post("/leave-request/{$leave->id}/comment", ['comment' => 'Hi'])->assertForbidden();

        [$stranger] = $this->employeeUser('Audit');
        $this->actingAs($stranger)->post("/leave-request/{$leave->id}/comment", ['comment' => 'Hi'])->assertForbidden();
        $this->assertSame(2, LeaveComment::count());
    }
}
