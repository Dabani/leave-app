<?php

namespace Tests\Feature\Leave;

use App\Mail\LeaveAttachmentReminder;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class AttachmentsTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
    }

    private function cert(string $name = 'cert.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    public function test_sick_leave_can_be_submitted_without_certificate_and_is_flagged_pending(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->post('/leave-request', $this->payload(['leave_type' => 'Sick Leave']))
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $leave = LeaveRequest::firstOrFail();
        $this->assertTrue($leave->attachment_pending);
    }

    public function test_certificate_given_at_submission_goes_to_the_private_disk(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Sick Leave', 'medical_certificate' => $this->cert(),
        ]))->assertSessionHasNoErrors();

        $leave = LeaveRequest::firstOrFail();
        $this->assertFalse($leave->attachment_pending);
        Storage::disk('local')->assertExists($leave->medical_certificate);
        Storage::disk('public')->assertMissing($leave->medical_certificate);
    }

    public function test_employee_uploads_the_certificate_later_even_after_approval(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->approved()->type('Sick Leave')->create();

        $this->actingAs($user)->post("/leave-requests/{$leave->id}/attachment", ['medical_certificate' => $this->cert()])
            ->assertSessionHas('success');

        $leave->refresh();
        $this->assertFalse($leave->attachment_pending);
        Storage::disk('local')->assertExists($leave->medical_certificate);
        $this->assertDatabaseHas('leave_comments', ['leave_request_id' => $leave->id, 'type' => 'system']);
    }

    public function test_hr_can_upload_on_behalf_but_other_people_cannot(): void
    {
        [, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create();
        [$stranger] = $this->employeeUser();

        $this->actingAs($stranger)->post("/leave-requests/{$leave->id}/attachment", ['medical_certificate' => $this->cert()])->assertForbidden();
        $this->actingAs($this->hod('Audit'))->post("/leave-requests/{$leave->id}/attachment", ['medical_certificate' => $this->cert()])->assertForbidden();
        $this->actingAs($this->hr())->post("/leave-requests/{$leave->id}/attachment", ['medical_certificate' => $this->cert()])->assertSessionHas('success');
    }

    public function test_late_upload_is_only_for_sick_leave_and_validated(): void
    {
        [$user, $employee] = $this->employeeUser();
        $casual = LeaveRequest::factory()->for($employee)->create();
        $sick   = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create();

        $this->actingAs($user)->post("/leave-requests/{$casual->id}/attachment", ['medical_certificate' => $this->cert()])->assertStatus(422);
        $this->actingAs($user)->post("/leave-requests/{$sick->id}/attachment", ['medical_certificate' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('medical_certificate');
        $this->actingAs($user)->post("/leave-requests/{$sick->id}/attachment", ['medical_certificate' => UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf')])->assertSessionHasErrors('medical_certificate');
    }

    public function test_line_management_can_open_the_attachment_and_strangers_cannot(): void
    {
        [$owner, $employee] = $this->employeeUser('Audit');
        $path = Storage::disk('local')->putFile('leave_attachments/medical', $this->cert());
        $leave = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create(['medical_certificate' => $path]);
        $url = "/leave-requests/{$leave->id}/attachments/medical";

        foreach ([$owner, $this->hod('Audit'), $this->hr(), $this->admin(), $this->managingPartner()] as $who) {
            $this->actingAs($who)->get($url)->assertOk();
        }
        $this->actingAs($this->hod('BSO'))->get($url)->assertForbidden();
        [$other] = $this->employeeUser('Audit');
        $this->actingAs($other)->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_legacy_public_files_are_still_served_and_can_be_secured(): void
    {
        [$owner, $employee] = $this->employeeUser();
        Storage::disk('public')->put('medical_certificates/old.pdf', 'legacy');
        $leave = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create(['medical_certificate' => 'medical_certificates/old.pdf']);

        $this->actingAs($owner)->get("/leave-requests/{$leave->id}/attachments/medical")->assertOk();

        $this->artisan('leave:secure-attachments')->assertExitCode(0);
        Storage::disk('public')->assertMissing('medical_certificates/old.pdf');
        Storage::disk('local')->assertExists('medical_certificates/old.pdf');
        $this->actingAs($owner)->get("/leave-requests/{$leave->id}/attachments/medical")->assertOk();
    }

    public function test_missing_file_is_a_404(): void
    {
        [$owner, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create();
        $this->actingAs($owner)->get("/leave-requests/{$leave->id}/attachments/medical")->assertNotFound();
        $this->actingAs($owner)->get("/leave-requests/{$leave->id}/attachments/other")->assertNotFound();
    }

    public function test_sick_leave_without_certificate_can_still_be_approved_and_edited(): void
    {
        [$user, $employee] = $this->employeeUser();
        $leave = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create();

        $monday = $this->monday(4);
        $this->actingAs($user)->put("/leave-request/{$leave->id}", $this->payload([
            'leave_type' => 'Sick Leave', 'leave_from' => $monday->toDateString(), 'leave_to' => $monday->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->actingAs($this->hr())->post("/admin/approve-leave/{$leave->id}")->assertSessionHas('success');
        $this->assertSame('Approved', $leave->fresh()->status);
    }

    public function test_approvers_see_the_attachment_link_or_the_pending_badge(): void
    {
        [, $employee] = $this->employeeUser('Audit');
        $path = Storage::disk('local')->putFile('leave_attachments/medical', $this->cert());
        $with    = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create(['medical_certificate' => $path]);
        $without = LeaveRequest::factory()->for($employee)->type('Sick Leave')->create();

        $this->actingAs($this->hod('Audit'))->get('/assessor/dashboard')->assertOk()
            ->assertSee("/leave-requests/{$with->id}/attachments/medical", false)
            ->assertSee('Medical certificate pending');
        $this->actingAs($this->hr())->get('/admin/manage-leave')->assertOk()
            ->assertSee("/leave-requests/{$with->id}/attachments/medical", false);
        $this->actingAs($this->hod('Audit'))->get("/leave-request/{$without->id}")->assertOk()->assertSee('Medical certificate pending');
    }

    public function test_reminder_command_mails_employee_and_hr_after_the_grace_period(): void
    {
        $this->hr();
        [, $employee] = $this->employeeUser();
        $old   = LeaveRequest::factory()->for($employee)->type('Sick Leave')->approved()
            ->between(now()->subDays(6)->toDateString(), now()->subDays(5)->toDateString())->create();
        $fresh = LeaveRequest::factory()->for($employee)->type('Sick Leave')->approved()
            ->between(now()->subDay()->toDateString(), now()->toDateString())->create();

        $this->artisan('leave:remind-attachments')->assertExitCode(0);

        Mail::assertSent(LeaveAttachmentReminder::class, fn ($m) => $m->leave->is($old) && !$m->forHr);
        Mail::assertSent(LeaveAttachmentReminder::class, fn ($m) => $m->leave->is($old) && $m->forHr);
        Mail::assertNotSent(LeaveAttachmentReminder::class, fn ($m) => $m->leave->is($fresh));
    }
}
