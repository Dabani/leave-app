<?php

namespace Database\Factories;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\LeaveComment>
 */
class LeaveCommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'leave_request_id' => LeaveRequest::factory(),
            'user_id'          => User::factory(),
            'body'             => fake()->sentence(),
            'type'             => 'comment',
            'visibility'       => 'all',
        ];
    }
}
