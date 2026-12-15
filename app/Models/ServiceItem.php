<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use Database\Factories\ServiceItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $service_visit_id
 * @property ServiceCategory $category
 * @property ServiceAction $action
 * @property string $description
 * @property int|null $price
 * @property int|null $next_service_km
 * @property int|null $next_service_months
 */
final class ServiceItem extends Model
{
    /** @use HasFactory<ServiceItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_visit_id',
        'category',
        'action',
        'description',
        'part_name',
        'part_number',
        'quantity',
        'price',
        'next_service_km',
        'next_service_months',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'quantity' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ServiceCategory::class,
            'action' => ServiceAction::class,
            'quantity' => 'decimal:2',
            'price' => 'integer',
            'next_service_km' => 'integer',
            'next_service_months' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $guard = static function (ServiceItem $item): void {
            $status = ServiceVisit::query()->toBase()->where('id', $item->getOriginal('service_visit_id') ?? $item->service_visit_id)->value('status');

            if ($status !== null && $status !== VisitStatus::Draft->value) {
                throw new DomainException("Yuborilgan tashrifning ishlarini o'zgartirib bo'lmaydi.");
            }
        };

        self::creating($guard);
        self::updating($guard);
        self::deleting($guard);
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }
}
