<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VisitStatus;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Eslatma: ishlar/dalillar `draft` holatida qo'shiladi, keyin holat o'zgartiriladi.
 *
 * @extends Factory<ServiceVisit>
 */
final class ServiceVisitFactory extends Factory
{
    protected $model = ServiceVisit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'workshop_id' => Workshop::factory()->verified(),
            'created_by_user_id' => User::factory(),
            'status' => VisitStatus::Draft,
            'visit_date' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'odometer_km' => fake()->numberBetween(1_000, 250_000),
            'workshop_note' => fake()->optional()->sentence(),
            'self_confirmed' => false,
            'odometer_anomaly' => false,
            'entered_late' => false,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VisitStatus::Submitted,
            'submitted_at' => now(),
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VisitStatus::Confirmed,
            'submitted_at' => now()->subHour(),
            'confirmed_at' => now(),
            'confirmed_by_user_id' => User::factory(),
        ]);
    }

    public function disputed(): static
    {
        return $this->confirmed()->state(fn (array $attributes): array => [
            'status' => VisitStatus::Disputed,
        ]);
    }
}
