<?php

namespace Tests\Feature\Dashboard;

use App\Models\LeaveRequest;
use App\Services\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    public function test_metrics_count_the_right_things(): void
    {
        [, $audit] = $this->employeeUser('Audit');
        [, $bso]   = $this->employeeUser('BSO');
        $today = today();

        LeaveRequest::factory()->for($audit)->approved()->between($today->copy()->subDay()->toDateString(), $today->copy()->addDay()->toDateString())->create();
        LeaveRequest::factory()->for($bso)->approved()->between($today->copy()->addDays(5)->toDateString(), $today->copy()->addDays(6)->toDateString())->create();
        LeaveRequest::factory()->for($audit)->create(['is_backdated' => true]);
        LeaveRequest::factory()->for($audit)->type('Sick Leave')->create();
        LeaveRequest::factory()->for($audit)->rejected()->create();

        $all = app(DashboardMetrics::class)->forUser(null);
        $this->assertSame(2, $all['kpis']['pending']);
        $this->assertSame(1, $all['kpis']['on_leave_today']);
        $this->assertSame(1, $all['kpis']['backdated_pending']);
        $this->assertSame(1, $all['kpis']['certificates_pending']);
        $this->assertCount(1, $all['upcoming']);
        $this->assertCount(12, $all['monthly']);

        $hod = $this->hod('BSO');
        $scoped = app(DashboardMetrics::class)->forUser($hod);
        $this->assertSame(0, $scoped['kpis']['pending'], 'an HOD only sees their own department');
        $this->assertSame(0, $scoped['kpis']['on_leave_today']);
        $this->assertSame('BSO department', $scoped['scope_label']);
    }

    public function test_staff_metrics_add_company_wide_figures(): void
    {
        $this->employeeUser('Audit');
        $data = app(DashboardMetrics::class)->forStaff();

        $this->assertArrayHasKey('pending_employees', $data['kpis']);
        $this->assertSame('Audit', $data['by_department']->first()['department']);
    }

    public function test_admin_and_hr_dashboards_render_with_and_without_data(): void
    {
        $hr = $this->hr();
        $admin = $this->admin();
        $this->actingAs($hr)->get('/admin/dashboard')->assertOk()->assertSee('HR Dashboard')->assertSee('Everyone is in today.');
        $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertSee('Admin Dashboard');

        [, $employee] = $this->employeeUser('Audit');
        LeaveRequest::factory()->for($employee)->approved()->between(today()->toDateString(), today()->toDateString())->create();
        LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($hr)->get('/admin/dashboard')->assertOk()->assertSee('Away today');
        foreach (['pending', 'approved', 'rejected', 'bogus'] as $status) {
            $this->actingAs($hr)->get('/admin/dashboard?status=' . $status)->assertOk();
        }
    }

    public function test_hod_and_mp_dashboards_show_the_team_strip(): void
    {
        $this->actingAs($this->hod('Audit'))->get('/assessor/dashboard')->assertOk()->assertSee('Audit department');
        $this->actingAs($this->managingPartner())->get('/assessor/dashboard')->assertOk()->assertSee('Company');
    }

    public function test_headers_stack_on_small_screens(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('w-full sm:w-96', false);
        $this->actingAs($this->hod('Audit'))->get('/assessor/dashboard')->assertOk()->assertSee('flex-col gap-3', false);
    }
}
