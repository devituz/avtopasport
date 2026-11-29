<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ServiceVisit;

/**
 * Egasiga: mashinasi uchun yangi tasdiqlangan xizmat yozuvi.
 */
final class VisitConfirmed extends AppNotification
{
    public function __construct(public readonly ServiceVisit $visit) {}

    protected function type(): string
    {
        return 'visit_confirmed';
    }

    protected function title(object $notifiable): string
    {
        return __('Yangi xizmat yozuvi tasdiqlandi');
    }

    protected function body(object $notifiable): string
    {
        $vehicle = $this->visit->vehicle;

        return __(':brand :model: :workshop ustaxonasida :date sanadagi tashrif tasdiqlandi.', [
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'workshop' => $this->visit->workshop->name,
            'date' => $this->visit->visit_date->format('d.m.Y'),
        ]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-check-badge';
    }

    protected function color(): string
    {
        return 'success';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::vehicle($this->visit->vehicle->public_id);
    }

    protected function meta(object $notifiable): array
    {
        return [
            'visit_public_id' => $this->visit->public_id,
            'vehicle_public_id' => $this->visit->vehicle->public_id,
        ];
    }
}
