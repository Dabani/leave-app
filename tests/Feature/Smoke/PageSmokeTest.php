<?php

namespace Tests\Feature\Smoke;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveComment;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Opens every GET page for every role and asserts the server never answers
 * with a 5xx. This is the net that catches "blade references an undefined
 * variable / missing method / missing route" regressions (HTTP 500).
 */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function seedWorld(): array
    {
        Department::factory()->create(['name' => 'Audit']);
        Department::factory()->create(['name' => 'BSO']);

        $admin   = User::factory()->admin()->create();
        $mp      = User::factory()->managingPartner()->create();
        $hod     = User::factory()->assessor('Audit')->create();
        $hodEmp  = Employee::factory()->for($hod)->department('Audit')->create();
        $adminEmp = Employee::factory()->for($admin)->department('Administration')->create();
        $user    = User::factory()->female()->create();
        $emp     = Employee::factory()->for($user)->department('Audit')->create();

        $pending  = LeaveRequest::factory()->for($emp)->create();
        $approved = LeaveRequest::factory()->for($emp)->approved()->between(now()->subDays(20)->toDateString(), now()->subDays(18)->toDateString())->create();
        $rejected = LeaveRequest::factory()->for($emp)->rejected()->create();
        $hodReq   = LeaveRequest::factory()->for($hodEmp)->create();
        $adminReq = LeaveRequest::factory()->for($adminEmp)->create();
        LeaveComment::factory()->create(['leave_request_id' => $pending->id, 'user_id' => $hod->id]);

        return compact('admin', 'mp', 'hod', 'user', 'emp', 'pending', 'approved', 'rejected', 'hodReq', 'adminReq');
    }

    public static function pagesProvider(): array
    {
        return [
            'user'    => ['user',  ['/dashboard', '/leave-history', '/my-profile', '/user/profile', '/user/profile/print', '/leave-request/create', '/profile', '/api/leave-calendar/blocked-dates']],
            'hod'     => ['hod',   ['/assessor/dashboard', '/dashboard', '/profile', '/leave-request/create']],
            'mp'      => ['mp',    ['/assessor/dashboard', '/profile']],
            'admin'   => ['admin', ['/admin/dashboard', '/admin/manage-employee', '/admin/manage-leave', '/admin/print-leave-report', '/admin/department-report/Audit', '/profile']],
        ];
    }

    #[DataProvider("pagesProvider")]
    public function test_pages_never_return_5xx(string $who, array $urls): void
    {
        $w = $this->seedWorld();
        $this->actingAs($w[$who]);

        foreach ($urls as $url) {
            $response = $this->get($url);
            $this->assertLessThan(500, $response->getStatusCode(), "{$who} GET {$url} returned {$response->getStatusCode()}");
        }
    }

    public function test_leave_request_detail_pages_render(): void
    {
        $w = $this->seedWorld();

        $this->actingAs($w['user'])->get("/leave-request/{$w['pending']->id}")->assertOk();
        $this->actingAs($w['user'])->get("/leave-request/{$w['pending']->id}/edit")->assertOk();
        $this->actingAs($w['admin'])->get("/leave-request/{$w['pending']->id}")->assertOk();
        $this->actingAs($w['hod'])->get("/leave-request/{$w['pending']->id}")->assertOk();
    }

    public function test_admin_exports_work(): void
    {
        $w = $this->seedWorld();

        $this->actingAs($w['admin'])->get('/admin/export-leave-requests')->assertOk();
        $this->actingAs($w['admin'])->get('/admin/export-employees')->assertOk();
        $this->actingAs($w['hod'])->get('/assessor/export-leave')->assertOk();
        $this->actingAs($w['mp'])->get('/assessor/export-leave')->assertOk();
    }
}
