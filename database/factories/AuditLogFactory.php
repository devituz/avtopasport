<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Faqat testlar uchun. Haqiqiy yozuvlar AuditLogger orqali (hash zanjiri bilan) yaratiladi.
 *
 * @extends Factory<AuditLog>
 */
final class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $payload = ['status' => 'confirmed'];

        return [
            'actor_user_id' => User::factory(),
            'entity_type' => (new ServiceVisit())->getMorphClass(),
            'entity_id' => fake()->numberBetween(1, 1000),
            'action' => 'visit.confirmed',
            'old_values' => null,
            'new_values' => $payload,
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'prev_hash' => null,
            'hash' => hash('sha256', (string) json_encode($payload).fake()->uuid()),
            'created_at' => now(),
        ];
    }
}
