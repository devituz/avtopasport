<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Dispute;

/**
 * Ustaxona adminlariga: tashrif bo'yicha egasi e'tiroz bildirdi.
 */
final class DisputeOpened extends AppNotification
{
    public function __construct(public readonly Dispute $dispute) {}

    protected function type(): string
    {
        return 'dispute_opened';
    }

    protected function title(object $notifiable): string
    {
        return __('Yangi e‘tiroz');
    }

    protected function body(object $notifiable): string
    {
        $visit = $this->dispute->visit;

        return __(':date sanadagi tashrif (:brand :model) bo‘yicha mashina egasi e‘tiroz bildirdi.', [
            'date' => $visit->visit_date->format('d.m.Y'),
            'brand' => $visit->vehicle->brand,
            'model' => $visit->vehicle->model,
        ]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-exclamation-triangle';
    }

    protected function color(): string
    {
        return 'warning';
    }

    protected function url(object $notifiable): string
    {
        $visit = $this->dispute->visit;

        return NotificationUrls::workshopVisit($visit->workshop->slug, $visit->public_id);
    }

    protected function meta(object $notifiable): array
    {
        return [
            'dispute_public_id' => $this->dispute->public_id,
            'visit_public_id' => $this->dispute->visit->public_id,
        ];
    }
}
