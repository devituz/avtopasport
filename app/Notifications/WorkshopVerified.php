<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Workshop;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Ustaxona adminiga: ustaxona platforma tomonidan tasdiqlandi.
 */
final class WorkshopVerified extends Notification
{
    use Queueable;

    public function __construct(public readonly Workshop $workshop) {}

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
            'type' => 'workshop_verified',
            'title' => 'Ustaxona tasdiqlandi',
            'message' => sprintf('"%s" ustaxonasi platforma tomonidan tasdiqlandi.', $this->workshop->name),
            'workshop_slug' => $this->workshop->slug,
        ];
    }
}
