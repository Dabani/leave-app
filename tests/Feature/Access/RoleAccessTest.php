<?php

namespace Tests\Feature\Access;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    public function test_guests_are_sent_to_login_everywhere(): void
    {
        foreach (['/dashboard', '/admin/dashboard', '/assessor/dashboard', '/leave-history', '/admin/manage-leave'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_root_redirects_each_role_to_its_home(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
        $this->actingAs($this->admin())->get('/')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($this->hod())->get('/')->assertRedirect(route('assessor.dashboard'));
        $this->actingAs($this->managingPartner())->get('/')->assertRedirect(route('assessor.dashboard'));
    }

    public function test_admin_pages_reject_non_admins(): void
    {
        [$user] = $this->employeeUser();
        foreach ([$user, $this->hod(), $this->managingPartner()] as $who) {
            foreach (['/admin/dashboard', '/admin/manage-employee', '/admin/manage-leave', '/admin/export-leave-requests'] as $url) {
                $this->actingAs($who)->get($url)->assertRedirect('/dashboard');
            }
        }
    }

    public function test_assessor_pages_reject_regular_employees(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/assessor/dashboard')->assertForbidden();
        $this->actingAs($user)->get('/assessor/export-leave')->assertForbidden();
    }

    public function test_role_change_is_not_possible_with_a_get_request(): void
    {
        $admin = $this->admin();
        [$user] = $this->employeeUser();

        $this->actingAs($admin)->get("/admin/manage-employee/role/{$user->id}?role=admin")->assertStatus(405);
        $this->assertSame('user', $user->fresh()->role);

        $this->actingAs($admin)->patch("/admin/manage-employee/role/{$user->id}", ['role' => 'assessor', 'heads_department' => 'Audit'])
            ->assertSessionHas('success');
        $this->assertSame('assessor', $user->fresh()->role);
        $this->assertSame('Audit', $user->fresh()->heads_department);
    }

    public function test_hod_role_requires_a_department(): void
    {
        $admin = $this->admin();
        [$user] = $this->employeeUser();

        $this->actingAs($admin)->patch("/admin/manage-employee/role/{$user->id}", ['role' => 'assessor'])
            ->assertSessionHasErrors('heads_department');
    }

    public function test_mail_preview_route_is_not_public(): void
    {
        $this->get('/test-email')->assertRedirect('/login');
    }

    public function test_account_with_leave_records_cannot_be_self_deleted(): void
    {
        [$user] = $this->employeeUser();

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password', null, 'userDeletion');
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_hr_is_a_separate_role_with_leave_back_office_access_but_no_system_admin_powers(): void
    {
        $hr = $this->hr();
        $this->assertFalse($hr->isAdmin());
        $this->assertTrue($hr->isStaff());
        [$user, $employee] = $this->employeeUser();
        $leave = \App\Models\LeaveRequest::factory()->for($employee)->create();

        $this->actingAs($hr)->get('/')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($hr)->get('/admin/dashboard')->assertOk();
        $this->actingAs($hr)->get('/admin/manage-leave')->assertOk();
        $this->actingAs($hr)->post("/admin/approve-leave/{$leave->id}")->assertSessionHas('success');

        // system administration stays admin-only
        $this->actingAs($hr)->patch("/admin/manage-employee/role/{$user->id}", ['role' => 'admin'])->assertRedirect('/dashboard');
        $this->actingAs($hr)->post("/admin/block-employee/{$user->id}")->assertRedirect('/dashboard');
        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_admin_can_assign_the_hr_role(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($this->admin())->patch("/admin/manage-employee/role/{$user->id}", ['role' => 'hr'])->assertSessionHas('success');
        $this->assertSame('hr', $user->fresh()->role);
    }
}
