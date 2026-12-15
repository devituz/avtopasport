<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Carbon;

/**
 * Tashrif Action'lari uchun umumiy validatsiya va ishlar ro'yxatini yozish (ichki yordamchi).
 */
final class VisitData
{
    public const MAX_ODOMETER_KM = 2_000_000;

    public const MAX_ITEMS = 50;

    public static function visitDate(mixed $value): Carbon
    {
        if ($value === null || $value === '') {
            throw new DomainException(__('Tashrif sanasini kiriting.'));
        }

        try {
            $date = Carbon::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value)->startOfDay();
        } catch (\Throwable) {
            throw new DomainException(__("Tashrif sanasi noto'g'ri."));
        }

        if ($date->isAfter(now()->startOfDay())) {
            throw new DomainException(__("Tashrif sanasi bugundan keyin bo'lishi mumkin emas."));
        }

        return $date;
    }

    public static function odometer(mixed $value): int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            throw new DomainException(__('Probegni (km) kiriting.'));
        }

        $km = (int) $value;

        if ($km < 0 || $km > self::MAX_ODOMETER_KM) {
            throw new DomainException(__("Probeg 0 dan 2 000 000 km gacha bo'lishi kerak."));
        }

        return $km;
    }

    public static function note(mixed $value): ?string
    {
        $note = $value !== null ? trim((string) $value) : '';

        return $note === '' ? null : mb_substr($note, 0, 5000);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{category: ServiceCategory, action: ServiceAction, description: string, part_name: ?string, part_number: ?string, quantity: string, price: ?int, next_service_km: ?int, next_service_months: ?int}>
     */
    public static function items(array $items): array
    {
        if (count($items) > self::MAX_ITEMS) {
            throw new DomainException(__('Bitta tashrifda ishlar soni :max tadan oshmasin.', ['max' => self::MAX_ITEMS]));
        }

        $result = [];

        foreach (array_values($items) as $index => $item) {
            $n = $index + 1;

            if (! is_array($item)) {
                throw new DomainException(__(":n-ish noto'g'ri.", ['n' => $n]));
            }

            $category = ($item['category'] ?? null) instanceof ServiceCategory ? $item['category'] : ServiceCategory::tryFrom((string) ($item['category'] ?? ''));
            $action = ($item['action'] ?? null) instanceof ServiceAction ? $item['action'] : ServiceAction::tryFrom((string) ($item['action'] ?? ''));
            $description = trim((string) ($item['description'] ?? ''));

            if ($category === null) {
                throw new DomainException(__(':n-ish: kategoriyani tanlang.', ['n' => $n]));
            }

            if ($action === null) {
                throw new DomainException(__(':n-ish: bajarilgan harakatni tanlang.', ['n' => $n]));
            }

            if ($description === '') {
                throw new DomainException(__(':n-ish: tavsif kiriting.', ['n' => $n]));
            }

            $quantity = $item['quantity'] ?? 1;

            if (! is_numeric($quantity) || (float) $quantity <= 0 || (float) $quantity > 999_999) {
                throw new DomainException(__(":n-ish: soni noto'g'ri.", ['n' => $n]));
            }

            $price = $item['price'] ?? null;

            if ($price !== null && $price !== '') {
                if (! is_numeric($price) || (int) $price < 0) {
                    throw new DomainException(__(":n-ish: narx noto'g'ri.", ['n' => $n]));
                }

                $price = (int) $price;
            } else {
                $price = null;
            }

            $nextKm = self::nullableInt($item['next_service_km'] ?? null, 100, 300_000);
            $nextMonths = self::nullableInt($item['next_service_months'] ?? null, 1, 120);

            if ($nextKm === false || $nextMonths === false) {
                throw new DomainException(__(":n-ish: keyingi xizmat muddati noto'g'ri.", ['n' => $n]));
            }

            $result[] = [
                'category' => $category,
                'action' => $action,
                'description' => mb_substr($description, 0, 2000),
                'part_name' => self::nullableString($item['part_name'] ?? null),
                'part_number' => self::nullableString($item['part_number'] ?? null),
                'quantity' => number_format((float) $quantity, 2, '.', ''),
                'price' => $price,
                'next_service_km' => $nextKm,
                'next_service_months' => $nextMonths,
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function writeItems(ServiceVisit $visit, array $items): void
    {
        foreach ($items as $item) {
            $visit->items()->create($item);
        }
    }

    /**
     * Audit uchun ishlarning qisqa ko'rinishi.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function itemsForAudit(array $items): array
    {
        return array_map(static fn (array $i): array => [
            'category' => $i['category'],
            'action' => $i['action'],
            'description' => $i['description'],
            'part_name' => $i['part_name'] ?? null,
            'quantity' => $i['quantity'] ?? null,
            'price' => $i['price'] ?? null,
        ], $items);
    }

    public static function ensureMember(User $user, Workshop $workshop): void
    {
        if ($user->roleIn($workshop) === null) {
            throw new DomainException(__("Siz bu ustaxonaning faol a'zosi emassiz."));
        }
    }

    /**
     * Bo'sh → null, chegarada butun son → int, aks holda false (xato).
     */
    private static function nullableInt(mixed $value, int $min, int $max): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || (int) $value < $min || (int) $value > $max) {
            return false;
        }

        return (int) $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        $value = $value !== null ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, 255);
    }
}
