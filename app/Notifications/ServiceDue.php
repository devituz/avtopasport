<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Vehicle;

/**
 * «Burilish» 3 (T027): egaga — keyingi xizmat vaqti yaqinlashdi, oxirgi marta qaysi servisda qilingani bilan.
 *
 */
final class ServiceDue extends AppNotification
{
    /**
     * @param  array{title: string, workshop: array{name: ?string}, due_date: ?string, status: string}  $row
     */
    public function __construct(public readonly Vehicle $vehicle, public readonly array $row) {}

    protected function type(): string
    {
        return 'service_due';
    }

    protected function title(object $notifiable): string
    {
        return $this->row['status'] === 'overdue'
            ? __('Xizmat muddati o‘tdi: :title', ['title' => $this->row['title']])
            : __('Xizmat vaqti yaqinlashdi: :title', ['title' => $this->row['title']]);
    }

    protected function body(object $notifiable): string
    {
        $name = $this->row['workshop']['name'] ?? null;

        return $name !== null
            ? __(':brand :model. Oxirgi marta :workshop servisida qilgansiz — bir tugma bilan qo‘ng‘iroq qiling.', ['brand' => $this->vehicle->brand, 'model' => $this->vehicle->model, 'workshop' => $name])
            : __(':brand :model uchun keyingi xizmat vaqti.', ['brand' => $this->vehicle->brand, 'model' => $this->vehicle->model]);
    }

    protected function icon(): string
    {
        return 'heroicon-o-bell-alert';
    }

    protected function color(): string
    {
        return $this->row['status'] === 'overdue' ? 'danger' : 'warning';
    }

    protected function url(object $notifiable): string
    {
        return NotificationUrls::vehicle($this->vehicle->public_id);
    }

    protected function meta(object $notifiable): array
    {
        return ['vehicle_public_id' => $this->vehicle->public_id];
    }
}
