<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone' => fake()->numerify('9#########'),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /** Requires roles to exist (RolesAndPermissionsSeeder). */
    public function owner(): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(Role::Owner->value));
    }

    /** Requires roles to exist (RolesAndPermissionsSeeder). */
    public function employee(): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(Role::Employee->value));
    }
}
