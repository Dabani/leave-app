<?php

namespace Tests\Feature\Access;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLeaveWorld;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase, CreatesLeaveWorld;

    public function test_unknown_url_renders_the_friendly_404_page(): void
    {
        $this->get('/does-not-exist')->assertNotFound()->assertSee('Page not found');
    }

    public function test_forbidden_page_shows_the_reason(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/assessor/dashboard')->assertForbidden()->assertSee('Access denied');
    }

    public function test_missing_leave_request_is_a_404_not_a_500(): void
    {
        [$user] = $this->employeeUser();
        $this->actingAs($user)->get('/leave-request/99999')->assertNotFound();
        $this->actingAs($this->admin())->post('/admin/approve-leave/99999')->assertSessionHas('error');
    }

    public function test_route_names_are_unique_so_route_cache_works(): void
    {
        $names = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => $route->getName())->filter()->values();

        $this->assertSame($names->unique()->count(), $names->count(), 'Duplicate route names: ' . $names->duplicates()->implode(', '));
    }
}
