<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Dispute;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Ustaxona adminlariga: tashrif bo'yicha egasi e'tiroz bildirdi.
 */
final class DisputeOpened extends Notification
{
    use Queueable;

    public function __construct(public readonly Dispute $dispute) {}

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
        $visit = $this->dispute->visit;

        return [
            'type' => 'dispute_opened',
            'title' => 'Yangi e‘tiroz',
            'message' => sprintf(
                '%s sanadagi tashrif (%s %s) bo‘yicha mashina egasi e‘tiroz bildirdi.',
                $visit->visit_date->format('d.m.Y'),
                $visit->vehicle->brand,
                $visit->vehicle->model,
            ),
            'dispute_public_id' => $this->dispute->public_id,
            'visit_public_id' => $visit->public_id,
        ];
    }
}
