<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'user',
            'gender' => fake()->randomElement(['male', 'female']),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin']);
    }

    public function hr(): static
    {
        return $this->state(fn () => ['role' => 'hr']);
    }

    public function managingPartner(): static
    {
        return $this->state(fn () => ['role' => 'managing_partner']);
    }

    /** Head of department (a.k.a. assessor). */
    public function assessor(string $department = 'Audit'): static
    {
        return $this->state(fn () => ['role' => 'assessor', 'heads_department' => $department]);
    }

    public function male(): static
    {
        return $this->state(fn () => ['gender' => 'male']);
    }

    public function female(): static
    {
        return $this->state(fn () => ['gender' => 'female']);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
