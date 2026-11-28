<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Ochiq token kerak bo'lsa: `ShareLink::factory()->withToken($token)`.
 *
 * @extends Factory<ShareLink>
 */
final class ShareLinkFactory extends Factory
{
    protected $model = ShareLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory()->claimed(),
            'created_by_user_id' => User::factory(),
            'label' => fake()->optional()->randomElement(['OLX xaridori', 'Avtoelon', 'Do‘stim']),
            'token_hash' => ShareLink::hashToken(Str::random(43)),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
            'view_count' => 0,
        ];
    }

    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes): array => ['token_hash' => ShareLink::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => ['expires_at' => now()->subDay()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => ['revoked_at' => now()]);
    }
}
