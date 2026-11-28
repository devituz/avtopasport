<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\Concerns\HasPublicId;
use App\Support\TrustResult;
use App\Support\TrustScore;
use Database\Factories\ServiceVisitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $vehicle_id
 * @property int $workshop_id
 * @property int $created_by_user_id
 * @property int|null $confirmed_by_user_id
 * @property int|null $amends_visit_id
 * @property VisitStatus $status
 * @property Carbon $visit_date
 * @property int $odometer_km
 * @property bool $self_confirmed
 * @property bool $odometer_anomaly
 * @property bool $entered_late
 * @property Carbon|null $submitted_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $owner_ack_at
 */
final class ServiceVisit extends Model
{
    /** @use HasFactory<ServiceVisitFactory> */
    use HasFactory;
    use HasPublicId;

    /**
     * Tasdiqlangan (immutable) yozuvda o'zgarishi mumkin bo'lgan ustunlar.
     *
     * @var list<string>
     */
    public const MUTABLE_WHEN_LOCKED = ['status', 'owner_ack_at', 'updated_at'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'vehicle_id',
        'workshop_id',
        'created_by_user_id',
        'confirmed_by_user_id',
        'amends_visit_id',
        'status',
        'visit_date',
        'odometer_km',
        'workshop_note',
        'owner_note',
        'rejected_reason',
        'self_confirmed',
        'odometer_anomaly',
        'entered_late',
        'submitted_at',
        'confirmed_at',
        'owner_ack_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'self_confirmed' => false,
        'odometer_anomaly' => false,
        'entered_late' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'visit_date' => 'date',
            'odometer_km' => 'integer',
            'self_confirmed' => 'boolean',
            'odometer_anomaly' => 'boolean',
            'entered_late' => 'boolean',
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'owner_ack_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (ServiceVisit $visit): void {
            $original = VisitStatus::from((string) $visit->getRawOriginal('status'));

            if ($visit->isDirty('status') && $visit->status !== $original && ! $original->canTransitionTo($visit->status)) {
                throw new DomainException(sprintf(
                    "Tashrif holatini \"%s\" dan \"%s\" ga o'tkazib bo'lmaydi.",
                    $original->label(),
                    $visit->status->label(),
                ));
            }

            if ($original->isImmutable()) {
                $forbidden = array_diff(array_keys($visit->getDirty()), self::MUTABLE_WHEN_LOCKED);

                if ($forbidden !== []) {
                    throw new DomainException("Tasdiqlangan tashrifni o'zgartirib bo'lmaydi. Xatoni faqat tuzatish yozuvi bilan to'g'irlash mumkin.");
                }
            }
        });

        static::deleting(static function (ServiceVisit $visit): void {
            if (VisitStatus::from((string) $visit->getRawOriginal('status')) !== VisitStatus::Draft) {
                throw new DomainException("Yuborilgan yoki tasdiqlangan tashrifni o'chirib bo'lmaydi.");
            }
        });
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Workshop, $this> */
    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /**
     * Bu yozuv tuzatayotgan asl tashrif.
     *
     * @return BelongsTo<ServiceVisit, $this>
     */
    public function amends(): BelongsTo
    {
        return $this->belongsTo(self::class, 'amends_visit_id');
    }

    /**
     * Shu tashrifni tuzatgan yozuv.
     *
     * @return HasOne<ServiceVisit, $this>
     */
    public function correction(): HasOne
    {
        return $this->hasOne(self::class, 'amends_visit_id');
    }

    /** @return HasMany<ServiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class);
    }

    /** @return HasMany<ServiceEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(ServiceEvidence::class);
    }

    /** @return HasMany<Dispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function isImmutable(): bool
    {
        return $this->status->isImmutable();
    }

    public function isDraft(): bool
    {
        return $this->status === VisitStatus::Draft;
    }

    public function isCorrection(): bool
    {
        return $this->amends_visit_id !== null;
    }

    public function trust(): TrustResult
    {
        return TrustScore::for($this);
    }
}
