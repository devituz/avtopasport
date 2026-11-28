<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkshopMember>
 */
final class WorkshopMemberFactory extends Factory
{
    protected $model = WorkshopMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workshop_id' => Workshop::factory(),
            'user_id' => User::factory(),
            'invited_phone' => null,
            'role' => WorkshopRole::Mechanic,
            'active' => true,
            'invited_by' => User::factory(),
            'joined_at' => now(),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => ['role' => WorkshopRole::Admin]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['active' => false]);
    }

    /**
     * Ro'yxatdan o'tmagan telefon raqamiga taklif.
     */
    public function invite(?string $phone = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => null,
            'invited_phone' => $phone ?? '+99891'.fake()->unique()->numerify('#######'),
            'joined_at' => null,
        ]);
    }
}
