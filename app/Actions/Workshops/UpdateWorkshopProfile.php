<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Workshop;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ustaxona profilini yangilash: nom, manzil, shahar, telefon, koordinata.
 * STIR, slug va holat bu yerda o'zgarmaydi. Ruxsat: WorkshopPolicy::update (chaqiruvchi tekshiradi).
 */
final class UpdateWorkshopProfile
{
    public const EDITABLE = ['name', 'address', 'city', 'phone', 'lat', 'lng'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $admin, Workshop $w, array $data): Workshop
    {
        $changes = array_intersect_key($data, array_flip(self::EDITABLE));

        foreach (['name' => __('Nomi'), 'address' => __('Manzil'), 'city' => __('Shahar')] as $field => $label) {
            $value = trim((string) ($changes[$field] ?? ''));

            if ($value === '') {
                throw new DomainException(__(':field kiritilishi shart.', ['field' => $label]));
            }

            $changes[$field] = $value;
        }

        try {
            $changes['phone'] = PhoneNormalizer::normalize((string) ($changes['phone'] ?? ''));
        } catch (InvalidArgumentException $e) {
            throw new DomainException($e->getMessage());
        }

        $changes['lat'] = self::coordinate($changes['lat'] ?? null, 90, __('Kenglik'));
        $changes['lng'] = self::coordinate($changes['lng'] ?? null, 180, __('Uzunlik'));

        return DB::transaction(static function () use ($admin, $w, $changes): Workshop {
            /** @var Workshop $workshop */
            $workshop = Workshop::query()->whereKey($w->getKey())->lockForUpdate()->firstOrFail();

            $old = $workshop->only(array_keys($changes));
            $workshop->fill($changes);

            if (! $workshop->isDirty()) {
                return $workshop;
            }

            $dirty = array_keys($workshop->getDirty());
            $workshop->save();

            AuditLogger::log(
                'workshop.profile_updated',
                $workshop,
                array_intersect_key($old, array_flip($dirty)),
                $workshop->only($dirty),
                $admin,
            );

            $w->setRawAttributes($workshop->getAttributes(), true);

            return $workshop;
        });
    }

    private static function coordinate(mixed $value, int $limit, string $label): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || abs((float) $value) > $limit) {
            throw new DomainException(__(":field noto'g'ri: -:limit dan :limit gacha bo'lishi kerak.", ['field' => $label, 'limit' => $limit]));
        }

        return (float) $value;
    }
}
