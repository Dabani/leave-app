<?php

namespace Tests\Feature\Api;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class LeaveCalendarApiTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    public function test_blocked_dates_contain_only_own_pending_and_approved_requests(): void
    {
        [$user, $employee] = $this->employeeUser();
        [, $other] = $this->employeeUser();
        $mine     = LeaveRequest::factory()->for($employee)->create();
        $approved = LeaveRequest::factory()->for($employee)->approved()->between($this->monday(5)->toDateString(), $this->monday(5)->addDay()->toDateString())->create();
        $rejected = LeaveRequest::factory()->for($employee)->rejected()->between($this->monday(7)->toDateString(), $this->monday(7)->addDay()->toDateString())->create();
        LeaveRequest::factory()->for($other)->create();

        $response = $this->actingAs($user)->getJson('/api/leave-calendar/blocked-dates')->assertOk();

        $ids = collect($response->json('blocked_dates'))->pluck('leave_id')->all();
        $this->assertEqualsCanonicalizing([$mine->id, $approved->id], $ids);
        $this->assertStringContainsString('pending Casual Leave', $response->json('blocked_dates.0.reason') . ' ' . $response->json('blocked_dates.1.reason'));
    }

    public function test_check_availability_detects_own_overlap_and_warns_about_department_congestion(): void
    {
        [$user, $employee] = $this->employeeUser('Audit');
        $from = $this->monday(3);
        LeaveRequest::factory()->for($employee)->between($from->toDateString(), $from->copy()->addDays(2)->toDateString())->create();

        $this->actingAs($user)->postJson('/api/leave-calendar/check-availability', [
            'leave_from' => $from->copy()->addDay()->toDateString(),
            'leave_to'   => $from->copy()->addDays(4)->toDateString(),
        ])->assertOk()->assertJson(['available' => false]);

        // free window, but two colleagues are away => medium warning
        $free = $this->monday(8);
        foreach (range(1, 2) as $_) {
            [, $colleague] = $this->employeeUser('Audit');
            LeaveRequest::factory()->for($colleague)->approved()->between($free->toDateString(), $free->copy()->addDay()->toDateString())->create();
        }

        $this->actingAs($user)->postJson('/api/leave-calendar/check-availability', [
            'leave_from' => $free->toDateString(),
            'leave_to'   => $free->copy()->addDay()->toDateString(),
        ])->assertOk()->assertJson(['available' => true, 'department_congestion' => 2])
          ->assertJsonPath('department_warnings.0.level', 'medium');
    }

    public function test_department_summary_lists_who_is_away(): void
    {
        [$user] = $this->employeeUser('Audit');
        [, $colleague] = $this->employeeUser('Audit');
        $day = $this->monday(3);
        LeaveRequest::factory()->for($colleague)->approved()->between($day->toDateString(), $day->copy()->addDay()->toDateString())->create();

        $this->actingAs($user)->getJson('/api/leave-calendar/department-summary?date=' . $day->toDateString())
            ->assertOk()->assertJsonPath('on_leave', 1)->assertJsonPath('department', 'Audit');
    }

    public function test_calendar_api_requires_authentication(): void
    {
        $this->getJson('/api/leave-calendar/blocked-dates')->assertUnauthorized();
    }
}
