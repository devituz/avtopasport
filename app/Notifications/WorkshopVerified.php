<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Workshop;

/**
 * Ustaxona adminiga: ustaxona platforma tomonidan tasdiqlandi.
 */
final class WorkshopVerified extends AppNotification
{
    public function __construct(public readonly Workshop $workshop) {}

    protected function type(): string
    {
        return 'workshop_verified';
    }

    protected function title(object $notifiable): string
    {
        return 'Ustaxona tasdiqlandi';
    }

    protected function body(object $notifiable): string
    {
        return sprintf('"%s" ustaxonasi platforma tomonidan tasdiqlandi.', $this->workshop->name);
    }

    protected function icon(): string
    {
        return 'heroicon-o-building-storefront';
    }

    protected function color(): string
    {
        return 'success';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::workshop($this->workshop->slug);
    }

    protected function meta(object $notifiable): array
    {
        return ['workshop_slug' => $this->workshop->slug];
    }
}
