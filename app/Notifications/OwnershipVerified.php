<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Ownership;

/**
 * Da'vogarga: moderator egalik da'vosini tasdiqladi.
 */
final class OwnershipVerified extends AppNotification
{
    public function __construct(public readonly Ownership $ownership) {}

    protected function type(): string
    {
        return 'ownership_verified';
    }

    protected function title(object $notifiable): string
    {
        return __('Egalik tasdiqlandi');
    }

    protected function body(object $notifiable): string
    {
        $vehicle = $this->ownership->vehicle;

        return __(':brand :model (VIN :vin) egaligingiz moderator tomonidan tasdiqlandi.', ['brand' => $vehicle->brand, 'model' => $vehicle->model, 'vin' => $vehicle->vin]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-shield-check';
    }

    protected function color(): string
    {
        return 'success';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::vehicle($this->ownership->vehicle->public_id);
    }

    protected function meta(object $notifiable): array
    {
        return [
            'ownership_id' => $this->ownership->getKey(),
            'vehicle_public_id' => $this->ownership->vehicle->public_id,
        ];
    }
}
