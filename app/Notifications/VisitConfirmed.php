<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ServiceVisit;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Egasiga: mashinasi uchun yangi tasdiqlangan xizmat yozuvi.
 */
final class VisitConfirmed extends Notification
{
    use Queueable;

    public function __construct(public readonly ServiceVisit $visit) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $vehicle = $this->visit->vehicle;

        return [
            'type' => 'visit_confirmed',
            'title' => 'Yangi xizmat yozuvi tasdiqlandi',
            'message' => sprintf(
                '%s %s: %s ustaxonasida %s sanadagi tashrif tasdiqlandi.',
                $vehicle->brand,
                $vehicle->model,
                $this->visit->workshop->name,
                $this->visit->visit_date->format('d.m.Y'),
            ),
            'visit_public_id' => $this->visit->public_id,
            'vehicle_public_id' => $vehicle->public_id,
        ];
    }
}
