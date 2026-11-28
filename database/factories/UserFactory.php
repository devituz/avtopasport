<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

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
            'phone' => '+99890'.fake()->unique()->numerify('#######'),
            'phone_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'platform_role' => PlatformRole::User,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'phone_verified_at' => null,
        ]);
    }

    public function moderator(): static
    {
        return $this->state(fn (array $attributes): array => [
            'platform_role' => PlatformRole::Moderator,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'platform_role' => PlatformRole::SuperAdmin,
        ]);
    }
}
