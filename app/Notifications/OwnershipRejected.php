<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Ownership;

/**
 * Da'vogarga: moderator egalik da'vosini rad etdi (sabab bilan).
 * Rad etilgan da'vogar mashina sahifasiga kira olmaydi — havola garajdagi "Rad etilgan da'volar" kartasiga.
 */
final class OwnershipRejected extends AppNotification
{
    public function __construct(public readonly Ownership $ownership) {}

    protected function type(): string
    {
        return 'ownership_rejected';
    }

    protected function title(object $notifiable): string
    {
        return __('Egalik da‘vosi rad etildi');
    }

    protected function body(object $notifiable): string
    {
        $vehicle = $this->ownership->vehicle;

        return __(':brand :model (VIN :vin) bo‘yicha da‘vongiz rad etildi. Sabab: :reason', [
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'vin' => $vehicle->vin,
            'reason' => (string) $this->ownership->rejection_reason,
        ]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-x-circle';
    }

    protected function color(): string
    {
        return 'danger';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::garage('rejected-claims');
    }

    protected function meta(object $notifiable): array
    {
        return [
            'ownership_id' => $this->ownership->getKey(),
            'vehicle_public_id' => $this->ownership->vehicle->public_id,
            'reason' => $this->ownership->rejection_reason,
        ];
    }
}
