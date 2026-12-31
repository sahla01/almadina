<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use App\Support\RolesBootstrap;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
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
            // Default to Admin so web feature tests have full ACL after roles are seeded.
            'role' => 'Admin',
            'role_id' => null,
            'country_id' => null,
            'branch_id' => null,
            'phone' => fake()->optional()->phoneNumber(),
            'is_active' => true,
            'last_login_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->role_id) {
                return;
            }

            RolesBootstrap::ensureSeeded();

            $role = Role::query()->where('name', $user->role)->first();
            if ($role) {
                $user->forceFill(['role_id' => $role->id])->saveQuietly();
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'Super Admin',
            'country_id' => null,
            'branch_id' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'Admin',
            'country_id' => null,
            'branch_id' => null,
        ]);
    }

    public function director(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'Director',
            'country_id' => null,
            'branch_id' => null,
        ]);
    }
}
