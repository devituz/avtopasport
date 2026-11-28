<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Vehicle;
use App\Models\VehiclePlate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehiclePlate>
 */
final class VehiclePlateFactory extends Factory
{
    protected $model = VehiclePlate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            // O'zbekiston formati: 01A123BC
            'plate' => fake()->randomElement(['01', '10', '20', '30', '40', '50', '60', '70', '80', '90'])
                .fake()->randomLetter()
                .fake()->numerify('###')
                .fake()->lexify('??'),
            'valid_from' => fake()->dateTimeBetween('-5 years', '-1 month')->format('Y-m-d'),
            'valid_to' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(static function (VehiclePlate $plate): void {
            $plate->plate = strtoupper($plate->plate);
        });
    }

    public function past(): static
    {
        return $this->state(fn (array $attributes): array => [
            'valid_from' => fake()->dateTimeBetween('-10 years', '-6 years')->format('Y-m-d'),
            'valid_to' => fake()->dateTimeBetween('-5 years', '-1 year')->format('Y-m-d'),
        ]);
    }
}
