<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EvidenceType;
use App\Models\ServiceEvidence;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceEvidence>
 */
final class ServiceEvidenceFactory extends Factory
{
    protected $model = ServiceEvidence::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->uuid().'.jpg';

        return [
            'service_visit_id' => ServiceVisit::factory(),
            'type' => EvidenceType::Photo,
            'disk' => 'evidence',
            'path' => 'evidence/'.$name,
            'original_name' => 'IMG_'.fake()->numerify('####').'.jpg',
            'mime' => 'image/jpeg',
            'size' => fake()->numberBetween(50_000, 5_000_000),
            'sha256' => hash('sha256', $name),
            'uploaded_by_user_id' => User::factory(),
        ];
    }
}
