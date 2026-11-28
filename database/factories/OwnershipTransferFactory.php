<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TransferStatus;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnershipTransfer>
 */
final class OwnershipTransferFactory extends Factory
{
    protected $model = OwnershipTransfer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory()->claimed(),
            'from_user_id' => User::factory(),
            'to_phone' => '+99893'.fake()->unique()->numerify('#######'),
            'to_user_id' => null,
            'status' => TransferStatus::Initiated,
            'expires_at' => now()->addHours(72),
            'decided_at' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => ['expires_at' => now()->subHour()]);
    }
}
