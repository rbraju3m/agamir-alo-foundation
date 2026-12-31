<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'mobile' => '017'.fake()->unique()->numerify('########'),
            'password' => static::$password ??= Hash::make('password1'),
            'locale' => 'en',
            // Named here, because actingAs() takes the user as made, and a missing column is an error.
            'member_id' => null,
            'photo_path' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
