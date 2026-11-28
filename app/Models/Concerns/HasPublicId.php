<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tashqi ko'rinadigan ULID `public_id`. URL'larda faqat shu ishlatiladi.
 *
 * @mixin Model
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(static function (Model $model): void {
            if (empty($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }

    /**
     * Model eventlari o'chirilgan holatda ham (masalan, seeder'dagi WithoutModelEvents)
     * yangi model public_id bilan yaratilishi uchun.
     */
    public function initializeHasPublicId(): void
    {
        if (empty($this->attributes['public_id'] ?? null)) {
            $this->attributes['public_id'] = (string) Str::ulid();
        }
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
