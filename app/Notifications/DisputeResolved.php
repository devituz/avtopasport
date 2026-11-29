<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\DisputeStatus;
use App\Models\Dispute;

/**
 * Ikkala tomonga (egasi va ustaxona adminlari): moderator nizoni hal qildi.
 * Havola oluvchiga qarab: e'tiroz ochgan ega → garajdagi mashina, ustaxona admini → paneldagi tashrif.
 */
final class DisputeResolved extends AppNotification
{
    public function __construct(public readonly Dispute $dispute) {}

    protected function type(): string
    {
        return 'dispute_resolved';
    }

    protected function title(object $notifiable): string
    {
        return __('E‘tiroz ko‘rib chiqildi');
    }

    protected function body(object $notifiable): string
    {
        $note = trim((string) $this->dispute->resolution_note);

        return __('Moderator qarori: :status.', ['status' => $this->dispute->status->label()]).($note !== '' ? ' '.$note : '');
    }

    protected function icon(): string
    {
        return 'heroicon-o-scale';
    }

    protected function color(): string
    {
        return $this->dispute->status === DisputeStatus::Upheld ? 'warning' : 'info';
    }

    protected function url(object $notifiable): string
    {
        $visit = $this->dispute->visit;

        if ($this->isOpener($notifiable)) {
            return NotificationUrls::vehicle($visit->vehicle->public_id);
        }

        return NotificationUrls::workshopVisit($visit->workshop->slug, $visit->public_id);
    }

    protected function meta(object $notifiable): array
    {
        return [
            'result' => $this->dispute->status->value,
            'resolution_note' => $this->dispute->resolution_note,
            'dispute_public_id' => $this->dispute->public_id,
            'visit_public_id' => $this->dispute->visit->public_id,
        ];
    }

    private function isOpener(object $notifiable): bool
    {
        return method_exists($notifiable, 'getKey')
            && (int) $notifiable->getKey() === (int) $this->dispute->opened_by_user_id;
    }
}
