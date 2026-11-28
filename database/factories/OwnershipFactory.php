<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OwnershipStatus;
use App\Models\Ownership;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ownership>
 */
final class OwnershipFactory extends Factory
{
    protected $model = Ownership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory()->claimed(),
            'user_id' => User::factory(),
            'status' => OwnershipStatus::Active,
            'started_at' => now()->subMonths(6),
            'ended_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => OwnershipStatus::PendingVerification]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OwnershipStatus::Ended,
            'started_at' => now()->subYears(3),
            'ended_at' => now()->subYear(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => OwnershipStatus::Rejected,
            'ended_at' => now(),
            'rejection_reason' => 'Hujjat mos kelmadi',
        ]);
    }
}
