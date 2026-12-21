<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class EditLeaveTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
    }

    public function test_employee_can_edit_a_pending_request(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->get("/leave-request/{$leave->id}/edit")->assertOk();

        $monday = $this->monday(4);
        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload([
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(3)->toDateString(),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertSame(4, $leave->fresh()->working_days_count);
    }

    public function test_changing_dates_resets_the_assessment_chain(): void
    {
        [$user, $employee] = $this->employeeUser();
        $hod = $this->hod();
        $leave = LeaveRequest::factory()->for($employee)->assessedApproved()->create(['assessed_by' => $hod->id]);

        $monday = $this->monday(5);
        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload([
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDay()->toDateString(),
        ]))->assertSessionHasNoErrors();

        $fresh = $leave->fresh();
        $this->assertNull($fresh->assessment_status);
        $this->assertNull($fresh->assessed_by);
        $this->assertSame('Pending', $fresh->status);
    }

    public function test_approved_requests_cannot_be_edited(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->approved()->create();

        $this->actingAs($user)->get("/leave-request/{$leave->id}/edit")->assertRedirect(route('dashboard'));
        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload())->assertRedirect(route('dashboard'));
        $this->assertSame('Approved', $leave->fresh()->status);
    }

    public function test_an_employee_cannot_open_or_edit_someone_elses_request(): void
    {
        [$user] = $this->employeeUser();
        [, $otherEmployee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($otherEmployee)->create();

        $this->actingAs($user)->get("/leave-request/{$leave->id}/edit")->assertNotFound();
        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload())->assertNotFound();
        $this->actingAs($user)->get("/leave-request/{$leave->id}")->assertForbidden();
    }

    public function test_detail_page_is_visible_to_owner_department_hod_admin_and_mp_but_not_to_other_hods(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $leave = LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($user)->get("/leave-request/{$leave->id}")->assertOk();
        $this->actingAs($this->hod('Audit'))->get("/leave-request/{$leave->id}")->assertOk();
        $this->actingAs($this->admin())->get("/leave-request/{$leave->id}")->assertOk();
        $this->actingAs($this->managingPartner())->get("/leave-request/{$leave->id}")->assertOk();
        $this->actingAs($this->hod('BSO'))->get("/leave-request/{$leave->id}")->assertForbidden();
    }
}
