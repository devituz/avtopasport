<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceItem>
 */
final class ServiceItemFactory extends Factory
{
    protected $model = ServiceItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_visit_id' => ServiceVisit::factory(),
            'category' => fake()->randomElement(ServiceCategory::cases()),
            'action' => fake()->randomElement(ServiceAction::cases()),
            'description' => fake()->sentence(),
            'part_name' => fake()->optional()->words(2, true),
            'part_number' => fake()->optional()->bothify('??-#####'),
            'quantity' => 1,
            'price' => fake()->optional()->numberBetween(50_000, 5_000_000),
        ];
    }
}
