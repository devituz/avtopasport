<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Dispute;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Ikkala tomonga (egasi va ustaxona adminlari): moderator nizoni hal qildi.
 */
final class DisputeResolved extends Notification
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
        return [
            'type' => 'dispute_resolved',
            'title' => 'E‘tiroz ko‘rib chiqildi',
            'message' => sprintf('Moderator qarori: %s.', $this->dispute->status->label()),
            'result' => $this->dispute->status->value,
            'resolution_note' => $this->dispute->resolution_note,
            'dispute_public_id' => $this->dispute->public_id,
            'visit_public_id' => $this->dispute->visit->public_id,
        ];
    }
}
