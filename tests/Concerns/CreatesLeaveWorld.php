<?php

namespace Tests\Concerns;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;

/**
 * Small helpers shared by the feature tests so each test reads like the
 * business scenario it verifies.
 */
trait CreatesLeaveWorld
{
    protected function department(string $name = 'Audit'): Department
    {
        return Department::firstOrCreate(['name' => $name], ['description' => $name]);
    }

    /** @return array{0: User, 1: Employee} */
    protected function employeeUser(string $department = 'Audit', string $gender = 'female', int $monthsOfService = 48, string $role = 'user'): array
    {
        $this->department($department);

        $user = User::factory()->create(['gender' => $gender, 'role' => $role]);
        $employee = Employee::factory()->for($user)->department($department)->hiredMonthsAgo($monthsOfService)->create();

        return [$user, $employee];
    }

    protected function hod(string $department = 'Audit'): User
    {
        [$user] = $this->employeeUser($department, 'male', 60, 'assessor');
        $user->update(['heads_department' => $department]);

        return $user;
    }

    protected function admin(): User
    {
        [$user] = $this->employeeUser('Administration', 'female', 60, 'admin');

        return $user;
    }

    protected function hr(): User
    {
        [$user] = $this->employeeUser('Administration', 'female', 60, 'hr');

        return $user;
    }

    protected function managingPartner(): User
    {
        [$user] = $this->employeeUser('Administration', 'male', 120, 'managing_partner');

        return $user;
    }

    /** A Monday N weeks from now – deterministic, never a weekend. */
    protected function monday(int $weeksAhead = 2): Carbon
    {
        return Carbon::now()->next(Carbon::MONDAY)->addWeeks($weeksAhead - 1)->startOfDay();
    }

    protected function payload(array $overrides = []): array
    {
        $from = $this->monday(2);

        return array_merge([
            'leave_type' => 'Casual Leave',
            'leave_from' => $from->toDateString(),
            'leave_to'   => $from->copy()->addDays(1)->toDateString(),
            'reason'     => 'Family matter',
        ], $overrides);
    }
}
