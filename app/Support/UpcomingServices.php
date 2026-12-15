<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Models\ServiceItem;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Support\Carbon;

/**
 * «Burilish» 3 (T027): mashinaning keyingi xizmatlari. Har kategoriya bo'yicha faqat eng so'nggi tasdiqlangan
 * yozuv olinadi (yangisi bo'lsa eskisi eslatilmaydi). Muddat = tashrif sanasi + oy, tashrif probegi + km.
 */
final class UpcomingServices
{
    /** Shuncha kun qolganda «yaqinlashdi». */
    public const SOON_DAYS = 30;

    /** Shuncha km qolganda «yaqinlashdi». */
    public const SOON_KM = 1_000;

    /**
     * @return list<array{item_id: int, title: string, category: string, category_label: string, due_date: ?string, due_km: ?int, km_left: ?int, days_left: ?int, status: string, last_date: ?string, workshop: array{name: ?string, phone: ?string, phone_display: ?string, contact_url: ?string}}>
     */
    public static function forVehicle(Vehicle $vehicle): array
    {
        $items = ServiceItem::query()
            ->whereHas('visit', static fn ($q) => $q->where('vehicle_id', $vehicle->getKey())->where('status', VisitStatus::Confirmed->value))
            ->where(static fn ($q) => $q->whereNotNull('next_service_km')->orWhereNotNull('next_service_months'))
            ->with('visit.workshop')
            ->get();

        $lastKm = (int) $vehicle->visits()
            ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])
            ->max('odometer_km');

        // Har kategoriya bo'yicha eng so'nggisi; shu kategoriyada keyinroq har qanday tasdiqlangan ish bo'lsa ham.
        $latestPerCategory = ServiceItem::query()
            ->join('service_visits', 'service_visits.id', '=', 'service_items.service_visit_id')
            ->where('service_visits.vehicle_id', $vehicle->getKey())
            ->where('service_visits.status', VisitStatus::Confirmed->value)
            ->selectRaw('service_items.category, max(service_visits.visit_date) as last_date')
            ->groupBy('service_items.category')
            ->pluck('last_date', 'category');

        $out = [];
        $seen = [];

        foreach ($items->sortByDesc(static fn (ServiceItem $i): string => $i->visit->visit_date->toDateString().'-'.str_pad((string) $i->id, 10, '0', STR_PAD_LEFT)) as $item) {
            $category = $item->category->value;
            $visitDate = $item->visit->visit_date;

            if (isset($seen[$category])) {
                continue;
            }

            $latest = $latestPerCategory[$category] ?? null;
            if ($latest !== null && Carbon::parse((string) $latest)->gt($visitDate)) {
                // Shu kategoriyada keyinroq ish qilingan (oraliqsiz) — eski eslatma kerak emas.
                $seen[$category] = true;

                continue;
            }

            $seen[$category] = true;
            $out[] = self::row($item, $lastKm);
        }

        usort($out, static fn (array $a, array $b): int => self::rank($a) <=> self::rank($b));

        return $out;
    }

    /**
     * @return array{item_id: int, title: string, category: string, category_label: string, due_date: ?string, due_km: ?int, km_left: ?int, days_left: ?int, status: string, last_date: ?string, workshop: array{name: ?string, phone: ?string, phone_display: ?string, contact_url: ?string}}
     */
    public static function row(ServiceItem $item, int $lastKm): array
    {
        $visit = $item->visit;
        $dueDate = $item->next_service_months !== null ? $visit->visit_date->copy()->addMonthsNoOverflow($item->next_service_months) : null;
        $dueKm = $item->next_service_km !== null ? $visit->odometer_km + $item->next_service_km : null;
        $daysLeft = $dueDate !== null ? (int) today()->diffInDays($dueDate, false) : null;
        $kmLeft = $dueKm !== null ? $dueKm - $lastKm : null;

        $status = 'ok';
        if (($daysLeft !== null && $daysLeft < 0) || ($kmLeft !== null && $kmLeft <= 0)) {
            $status = 'overdue';
        } elseif (($daysLeft !== null && $daysLeft <= self::SOON_DAYS) || ($kmLeft !== null && $kmLeft <= self::SOON_KM)) {
            $status = 'soon';
        }

        /** @var Workshop|null $workshop */
        $workshop = $visit->workshop;
        $visible = $workshop !== null && $workshop->status !== WorkshopStatus::Blocked;
        $phone = $visible && filled($workshop->phone) ? (string) $workshop->phone : null;

        return [
            'item_id' => $item->id,
            'title' => $item->description,
            'category' => $item->category->value,
            'category_label' => $item->category->label(),
            'due_date' => $dueDate?->toDateString(),
            'due_km' => $dueKm,
            'km_left' => $kmLeft,
            'days_left' => $daysLeft,
            'status' => $status,
            'last_date' => $visit->visit_date->toDateString(),
            'workshop' => [
                'name' => $visible ? $workshop->name : null,
                'phone' => $phone,
                'phone_display' => $phone !== null ? PhoneNormalizer::display($phone) : null,
                'contact_url' => $visible ? route('workshop.contact', ['workshop' => $workshop->slug]) : null,
            ],
        ];
    }

    /**
     * @param  array{status: string, days_left: ?int, km_left: ?int}  $row
     */
    private static function rank(array $row): int
    {
        $order = ['overdue' => 0, 'soon' => 1, 'ok' => 2][$row['status']] ?? 3;
        $days = $row['days_left'] ?? (int) (($row['km_left'] ?? 100_000) / 50); // ~50 km/kun taxmin — faqat tartiblash uchun

        return $order * 1_000_000 + max(-99_999, min(99_999, $days)) + 100_000;
    }
}
