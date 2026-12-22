<?php

namespace Database\Factories;

use App\Models\IdentityClient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<IdentityClient>
 */
class IdentityClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug'          => fake()->unique()->slug(2),
            'name'          => fake()->company(),
            'issuer'        => 'https://identity.test',
            'client_id'     => (string) Str::uuid(),
            'client_secret' => Str::random(40),
            'scopes'        => 'openid profile email',
        ];
    }
}
