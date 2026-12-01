<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '628'.fake()->unique()->numerify('##########'),
            'password' => static::$password ??= Hash::make('password-12345'),
            'role' => Role::EventAdmin,
            'is_active' => true,
        ];
    }

    public function mainAdmin(): static
    {
        return $this->state(['role' => Role::MainAdmin]);
    }

    public function eventAdmin(): static
    {
        return $this->state(['role' => Role::EventAdmin]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
