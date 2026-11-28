<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\OwnershipTransfer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Yangi egaga: mashina egaligini qabul qilish taklifi.
 */
final class TransferInitiated extends Notification
{
    use Queueable;

    public function __construct(public readonly OwnershipTransfer $transfer) {}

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
        $vehicle = $this->transfer->vehicle;

        return [
            'type' => 'transfer_initiated',
            'title' => 'Egalikni qabul qilish taklifi',
            'message' => sprintf(
                '%s %s (%d) egaligini sizga topshirish taklif qilindi. Muddat: %s gacha.',
                $vehicle->brand,
                $vehicle->model,
                $vehicle->year,
                $this->transfer->expires_at->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            ),
            'transfer_public_id' => $this->transfer->public_id,
            'vehicle_public_id' => $vehicle->public_id,
        ];
    }
}
