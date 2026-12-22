<?php

namespace Database\Factories;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    public function definition(): array
    {
        return [
            'email'    => fake()->unique()->safeEmail(),
            'password' => 'correct horse battery',
        ];
    }

    public function invited(): static
    {
        return $this->state(fn () => ['email' => null, 'password' => null]);
    }

    public function withTwoFactor(string $secret): static
    {
        return $this->afterCreating(fn ($admin) => $admin->forceFill([
            'two_factor_secret'       => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save());
    }
}
