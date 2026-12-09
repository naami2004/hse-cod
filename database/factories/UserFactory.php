<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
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
            'ad_guid' => (string) Str::uuid(),
            'username' => fake()->unique()->userName(),
            'display_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'department_id' => null,
            'service' => null,
            'role' => UserRole::User,
            'is_local_admin' => false,
            'is_active' => true,
            'locale' => 'fr',
            'theme' => 'modern',
            'password' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::Admin]);
    }

    public function inspector(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::HseInspector]);
    }

    public function localAdmin(): static
    {
        return $this->state(fn (): array => [
            'ad_guid' => null,
            'role' => UserRole::Admin,
            'is_local_admin' => true,
            'password' => static::$password ??= Hash::make('password'),
        ]);
    }

    public function localInspector(): static
    {
        return $this->state(fn (): array => [
            'ad_guid' => null,
            'role' => UserRole::HseInspector,
            'is_local_admin' => false,
            'password' => static::$password ??= Hash::make('password'),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function withPassword(string $password = 'password'): static
    {
        return $this->state(fn (): array => ['password' => Hash::make($password)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function forDirectory(string $guid, string $username): static
    {
        return $this->state(fn (): array => [
            'ad_guid' => $guid,
            'username' => $username,
            'password' => null,
        ]);
    }
}
