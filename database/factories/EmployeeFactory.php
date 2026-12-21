<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'    => User::factory(),
            'department' => 'Audit',
            'status'     => 'active',
            'leave_year' => (int) date('Y'),
            'hire_date'  => now()->subYears(4)->toDateString(),
        ];
    }

    public function department(string $department): static
    {
        return $this->state(fn () => ['department' => $department]);
    }

    public function hiredMonthsAgo(int $months): static
    {
        return $this->state(fn () => ['hire_date' => now()->subMonths($months)->toDateString()]);
    }

    public function blocked(): static
    {
        return $this->state(fn () => ['status' => 'blocked']);
    }
}
