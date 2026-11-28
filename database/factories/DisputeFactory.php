<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dispute>
 */
final class DisputeFactory extends Factory
{
    protected $model = Dispute::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_visit_id' => ServiceVisit::factory()->disputed(),
            'opened_by_user_id' => User::factory(),
            'reason' => 'Bu ish bajarilmagan, men bu kuni ustaxonaga bormaganman.',
            'status' => DisputeStatus::Open,
        ];
    }

    public function responded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DisputeStatus::WorkshopResponded,
            'workshop_response' => 'Ish bajarilgan, chek ilova qilingan.',
        ]);
    }
}
