<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\OwnershipTransfer;

/**
 * Yangi egaga: mashina egaligini qabul qilish taklifi (garaj bosh sahifasida "Kiruvchi takliflar").
 */
final class TransferInitiated extends AppNotification
{
    public function __construct(public readonly OwnershipTransfer $transfer) {}

    protected function type(): string
    {
        return 'transfer_initiated';
    }

    protected function title(object $notifiable): string
    {
        return __('Egalikni qabul qilish taklifi');
    }

    protected function body(object $notifiable): string
    {
        $vehicle = $this->transfer->vehicle;

        return __(':brand :model (:year) egaligini sizga topshirish taklif qilindi. Muddat: :until gacha.', [
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'year' => (int) $vehicle->year,
            'until' => $this->transfer->expires_at->timezone((string) config('app.timezone'))->format('d.m.Y H:i'),
        ]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-arrows-right-left';
    }

    protected function color(): string
    {
        return 'primary';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::garage();
    }

    protected function meta(object $notifiable): array
    {
        return [
            'transfer_public_id' => $this->transfer->public_id,
            'vehicle_public_id' => $this->transfer->vehicle->public_id,
        ];
    }
}
