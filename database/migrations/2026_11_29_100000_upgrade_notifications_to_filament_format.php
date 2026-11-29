<?php

declare(strict_types=1);

use App\Notifications\AppNotification;
use App\Notifications\NotificationUrls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FR-11: eski bildirishnomalar oddiy massiv edi (`title`, `message`, `*_public_id`) — Filament qo'ng'irog'i
 * faqat `data.format = filament` yozuvlarni ko'rsatadi. Eski yozuvlar yangi formatga o'tkaziladi (o'qilgan/o'qilmagan
 * holati va sanasi saqlanadi), domen kalitlari va `message` ham qoladi.
 *
 * O'qishda moslashuvchan qatlam o'rniga ma'lumot yangilandi: Filament'ning Livewire komponenti so'rovni o'zi quradi
 * (`where data->format = filament`), uni qayta yozish ikki panelda ham o'zgartirish talab qilardi.
 * Idempotent: `format` bor yozuvlarga tegilmaydi. down() — no-op (yangi format eski kalitlarni ham saqlaydi).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->orderBy('id')->each(function (object $row): void {
            /** @var array<string, mixed>|null $data */
            $data = json_decode((string) $row->data, true);

            if (! is_array($data) || ($data['format'] ?? null) === 'filament') {
                return;
            }

            $upgraded = $this->upgrade($data, (int) $row->notifiable_id);

            if ($upgraded !== null) {
                DB::table('notifications')->where('id', $row->id)->update([
                    'data' => json_encode($upgraded, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function down(): void
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function upgrade(array $data, int $notifiableId): ?array
    {
        $type = (string) ($data['type'] ?? '');
        $visitId = isset($data['visit_public_id']) ? (string) $data['visit_public_id'] : null;

        [$icon, $color, $url] = match ($type) {
            'visit_confirmed' => ['heroicon-o-check-badge', 'success', isset($data['vehicle_public_id']) ? NotificationUrls::vehicle((string) $data['vehicle_public_id']) : null],
            'dispute_opened' => ['heroicon-o-exclamation-triangle', 'warning', $this->workshopVisitUrl($visitId)],
            'dispute_resolved' => ['heroicon-o-scale', ($data['result'] ?? null) === 'upheld' ? 'warning' : 'info', $this->disputeResolvedUrl($data, $visitId, $notifiableId)],
            'transfer_initiated' => ['heroicon-o-arrows-right-left', 'primary', NotificationUrls::garage()],
            'workshop_verified' => ['heroicon-o-building-storefront', 'success', isset($data['workshop_slug']) ? NotificationUrls::workshop((string) $data['workshop_slug']) : null],
            default => [null, null, null],
        };

        if ($icon === null) {
            return null;
        }

        $body = (string) ($data['message'] ?? '');
        $note = trim((string) ($data['resolution_note'] ?? ''));

        if ($type === 'dispute_resolved' && $note !== '') {
            $body .= ' '.$note;
        }

        $meta = $data;
        unset($meta['title']);

        return AppNotification::payload((string) ($data['title'] ?? ''), $body, $icon, $color, $url, $meta);
    }

    private function workshopVisitUrl(?string $visitPublicId): ?string
    {
        if ($visitPublicId === null) {
            return null;
        }

        $slug = DB::table('service_visits')
            ->join('workshops', 'workshops.id', '=', 'service_visits.workshop_id')
            ->where('service_visits.public_id', $visitPublicId)
            ->value('workshops.slug');

        return $slug !== null ? NotificationUrls::workshopVisit((string) $slug, $visitPublicId) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function disputeResolvedUrl(array $data, ?string $visitPublicId, int $notifiableId): ?string
    {
        $openerId = DB::table('disputes')->where('public_id', (string) ($data['dispute_public_id'] ?? ''))->value('opened_by_user_id');

        if ($openerId !== null && (int) $openerId === $notifiableId && $visitPublicId !== null) {
            $vehicleId = DB::table('service_visits')
                ->join('vehicles', 'vehicles.id', '=', 'service_visits.vehicle_id')
                ->where('service_visits.public_id', $visitPublicId)
                ->value('vehicles.public_id');

            return $vehicleId !== null ? NotificationUrls::vehicle((string) $vehicleId) : null;
        }

        return $this->workshopVisitUrl($visitPublicId);
    }
};
