<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<VehicleAccessGrant>
 */
final class VehicleAccessGrantFactory extends Factory
{
    protected $model = VehicleAccessGrant::class;

    /**
     * Sukut bo'yicha: ustaxona kodni ishlatgan, 24 soat amal qiladigan aktiv grant.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory()->claimed(),
            'workshop_id' => Workshop::factory()->verified(),
            'granted_by_user_id' => User::factory(),
            'code_hash' => Hash::make('123456'),
            'code_expires_at' => now()->addMinutes(10),
            'expires_at' => now()->addDay(),
            'redeemed_at' => now(),
            'revoked_at' => null,
        ];
    }

    /**
     * Hali ishlatilmagan kod.
     */
    public function pendingCode(string $code = '123456'): static
    {
        return $this->state(fn (array $attributes): array => [
            'workshop_id' => null,
            'code_hash' => Hash::make($code),
            'code_expires_at' => now()->addMinutes(10),
            'expires_at' => null,
            'redeemed_at' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => ['expires_at' => now()->subHour()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => ['revoked_at' => now()]);
    }
}
