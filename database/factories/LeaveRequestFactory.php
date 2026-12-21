<?php

namespace Database\Factories;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    public function definition(): array
    {
        $from = now()->addDays(10)->startOfWeek();   // a Monday

        return [
            'employee_id' => Employee::factory(),
            'leave_type'  => 'Casual Leave',
            'leave_from'  => $from->toDateString(),
            'leave_to'    => $from->copy()->addDays(2)->toDateString(),
            'reason'      => fake()->sentence(),
            'status'      => 'Pending',
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'Approved']);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => 'Rejected']);
    }

    public function type(string $type): static
    {
        return $this->state(fn () => ['leave_type' => $type]);
    }

    public function between(string $from, string $to): static
    {
        return $this->state(fn () => ['leave_from' => $from, 'leave_to' => $to]);
    }

    public function assessedApproved(): static
    {
        return $this->state(fn () => ['assessment_status' => 'assessed_approved', 'assessed_at' => now()]);
    }
}
