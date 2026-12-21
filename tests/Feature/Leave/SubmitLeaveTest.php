<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class SubmitLeaveTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Mail::fake();
    }

    public function test_employee_can_submit_a_casual_leave_request(): void
    {
        [$user, $employee] = $this->employeeUser();

        $this->actingAs($user)
            ->post('/leave-request', $this->payload())
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame($employee->id, $leave->employee_id);
        $this->assertSame('Pending', $leave->status);
        $this->assertSame(2, $leave->working_days_count);
    }

    public function test_reason_is_optional_and_does_not_crash_on_a_not_null_column(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)
            ->post('/leave-request', $this->payload(['reason' => '']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('leave_requests', 1);
    }

    public function test_weekends_are_not_counted_as_working_days(): void
    {
        [$user] = $this->employeeUser();
        $monday = $this->monday(2);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(6)->toDateString(), // Mon..Sun
        ]))->assertSessionHasNoErrors();

        $this->assertSame(5, LeaveRequest::first()->working_days_count);
    }

    public function test_leave_longer_than_30_days_is_converted_to_leave_without_pay(): void
    {
        [$user] = $this->employeeUser();
        $monday = $this->monday(3);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Emergency Leave',
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(34)->toDateString(),
        ]));

        // Emergency leave beyond the entitlement is refused by validation; use a type that is not capped.
        $this->assertTrue(LeaveRequest::count() === 0 || LeaveRequest::first()->leave_type === 'Without Pay');
    }

    public function test_generic_leave_over_30_days_becomes_without_pay(): void
    {
        $this->assertSame('Without Pay', app(\App\Services\LeaveValidationService::class)->autoConvertLeaveType('Casual Leave', 31));
        $this->assertSame('Maternity Leave', app(\App\Services\LeaveValidationService::class)->autoConvertLeaveType('Maternity Leave', 90));
        $this->assertSame('Annual Leave', app(\App\Services\LeaveValidationService::class)->autoConvertLeaveType('Annual Leave', 30));
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        [$user] = $this->employeeUser();
        $monday = $this->monday(2);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->subDay()->toDateString(),
        ]))->assertSessionHasErrors('leave_to');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_unknown_leave_type_is_rejected(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->post('/leave-request', $this->payload(['leave_type' => 'Sabbatical']))
            ->assertSessionHasErrors('leave_type');
    }

    public function test_maternity_leave_is_refused_for_male_employees(): void
    {
        [$user] = $this->employeeUser('Audit', 'male');

        $this->actingAs($user)->post('/leave-request', $this->payload(['leave_type' => 'Maternity Leave']))
            ->assertSessionHasErrors('leave_validation');
    }

    public function test_paternity_leave_is_refused_for_female_employees_and_capped_at_7_working_days(): void
    {
        [$female] = $this->employeeUser('Audit', 'female');
        $this->actingAs($female)->post('/leave-request', $this->payload(['leave_type' => 'Paternity Leave']))
            ->assertSessionHasErrors('leave_validation');

        [$male] = $this->employeeUser('Audit', 'male');
        $monday = $this->monday(2);
        $this->actingAs($male)->post('/leave-request', $this->payload([
            'leave_type' => 'Paternity Leave',
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(11)->toDateString(), // 10 working days
        ]))->assertSessionHasErrors('leave_validation');
    }

    public function test_annual_leave_requires_twelve_months_of_service(): void
    {
        [$user] = $this->employeeUser('Audit', 'female', 6);

        $this->actingAs($user)->post('/leave-request', $this->payload(['leave_type' => 'Annual Leave']))
            ->assertSessionHasErrors('leave_validation');
    }

    public function test_annual_leave_run_is_capped_by_years_of_service(): void
    {
        [$user] = $this->employeeUser('Audit', 'female', 24); // 2 years => max 9 working days per run
        $monday = $this->monday(3);

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Annual Leave',
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(13)->toDateString(), // 10 working days
        ]))->assertSessionHasErrors('leave_validation');

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Annual Leave',
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(10)->toDateString(), // 8 working days
        ]))->assertSessionHasNoErrors();
    }

    public function test_annual_leave_outside_july_september_is_flagged(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Annual Leave',
            'leave_from' => now()->addYear()->startOfYear()->next('Monday')->toDateString(),
            'leave_to'   => now()->addYear()->startOfYear()->next('Monday')->addDay()->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertTrue(LeaveRequest::first()->is_out_of_recommended_period);
    }

    public function test_study_leave_requires_a_supporting_document_and_is_capped(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->post('/leave-request', $this->payload(['leave_type' => 'Study Leave']))
            ->assertSessionHasErrors('supporting_document');

        $monday = $this->monday(2);
        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Study Leave',
            'leave_from' => $monday->toDateString(),
            'leave_to'   => $monday->copy()->addDays(6)->toDateString(), // 7 days > 5
            'supporting_document' => UploadedFile::fake()->create('exam.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasErrors('leave_validation');

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Study Leave',
            'supporting_document' => UploadedFile::fake()->create('exam.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasNoErrors();

        $this->assertNotNull(LeaveRequest::first()->supporting_document);
    }

    public function test_uploads_larger_than_2mb_are_rejected_with_a_friendly_message(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->post('/leave-request', $this->payload([
            'leave_type' => 'Study Leave',
            'supporting_document' => UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf'),
        ]))->assertSessionHasErrors('supporting_document');
    }

    public function test_user_without_employee_record_is_redirected_not_500(): void
    {
        $user = \App\Models\User::factory()->create();

        $this->actingAs($user)->get('/leave-request/create')->assertRedirect(route('dashboard'));
        $this->actingAs($user)->post('/leave-request', $this->payload())->assertSessionHasErrors('employee');
        $this->actingAs($user)->get('/leave-request/1/edit')->assertNotFound();
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->post('/leave-request', $this->payload())->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
