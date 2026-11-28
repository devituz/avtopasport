<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
final class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    private const VIN_ALPHABET = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$brand, $model] = fake()->randomElement([
            ['Chevrolet', 'Cobalt'],
            ['Chevrolet', 'Gentra'],
            ['Chevrolet', 'Malibu'],
            ['Chevrolet', 'Tracker'],
            ['Chevrolet', 'Damas'],
            ['BYD', 'Song Plus'],
            ['Kia', 'K5'],
            ['Hyundai', 'Sonata'],
        ]);

        return [
            'vin' => self::makeVin(),
            'brand' => $brand,
            'model' => $model,
            'year' => fake()->numberBetween(2008, (int) date('Y')),
            'color' => fake()->randomElement(['Oq', 'Qora', 'Kulrang', 'Kumush', 'Ko‘k', 'Qizil']),
            'engine' => fake()->optional()->randomElement(['1.5 L', '1.6 L', '2.0 L', 'Elektr']),
            'status' => VehicleStatus::Unclaimed,
            'created_by_workshop_id' => null,
            'created_by_user_id' => User::factory(),
        ];
    }

    public function claimed(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => VehicleStatus::Claimed]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => VehicleStatus::Verified]);
    }

    public function byWorkshop(?Workshop $workshop = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VehicleStatus::Unclaimed,
            'created_by_workshop_id' => $workshop ?? Workshop::factory(),
        ]);
    }

    /**
     * ISO 3779 check digit'i to'g'ri bo'lgan tasodifiy VIN.
     */
    public static function makeVin(): string
    {
        $chars = '';
        for ($i = 0; $i < 17; $i++) {
            $chars .= self::VIN_ALPHABET[random_int(0, strlen(self::VIN_ALPHABET) - 1)];
        }

        $values = [
            'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8,
            'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4, 'N' => 5, 'P' => 7, 'R' => 9,
            'S' => 2, 'T' => 3, 'U' => 4, 'V' => 5, 'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
        ];
        $weights = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;
        foreach (str_split($chars) as $index => $char) {
            $value = ctype_digit($char) ? (int) $char : $values[$char];
            $sum += $value * $weights[$index];
        }

        $remainder = $sum % 11;
        $chars[8] = $remainder === 10 ? 'X' : (string) $remainder;

        return $chars;
    }
}
