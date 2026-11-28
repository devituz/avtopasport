<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WorkshopStatus;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workshop>
 */
final class WorkshopFactory extends Factory
{
    protected $model = Workshop::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company().' Servis';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'stir' => fake()->unique()->numerify('#########'),
            'address' => fake()->streetAddress(),
            'city' => fake()->randomElement(['Toshkent', 'Samarqand', 'Andijon', 'Farg‘ona', 'Buxoro', 'Namangan']),
            'phone' => '+99871'.fake()->numerify('#######'),
            'lat' => fake()->latitude(37, 45),
            'lng' => fake()->longitude(56, 73),
            'status' => WorkshopStatus::Pending,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WorkshopStatus::Verified,
            'verified_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => WorkshopStatus::Suspended]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => WorkshopStatus::Blocked]);
    }
}
