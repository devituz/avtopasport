<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $public_id
 * @property string $vin
 * @property string $brand
 * @property string $model
 * @property int $year
 * @property string $color
 * @property string|null $engine
 * @property string|null $photo_path Egasi yuklagan rasm (`evidence` diski) — UpdateVehiclePhoto / RemoveVehiclePhoto orqali
 * @property VehicleStatus $status
 */
final class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    use HasPublicId;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'vin',
        'brand',
        'model',
        'year',
        'color',
        'engine',
        'status',
        'created_by_workshop_id',
        'created_by_user_id',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'unclaimed',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VehicleStatus::class,
            'year' => 'integer',
        ];
    }

    /** @return HasMany<VehiclePlate, $this> */
    public function plates(): HasMany
    {
        return $this->hasMany(VehiclePlate::class);
    }

    /** @return HasMany<Ownership, $this> */
    public function ownerships(): HasMany
    {
        return $this->hasMany(Ownership::class);
    }

    /**
     * Joriy egalik: ended_at null va holati pending_verification yoki active.
     *
     * @return HasOne<Ownership, $this>
     */
    public function currentOwnership(): HasOne
    {
        return $this->hasOne(Ownership::class)
            ->whereNull('ended_at')
            ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value]);
    }

    /** @return HasMany<ServiceVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class);
    }

    /** @return HasMany<ShareLink, $this> */
    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class);
    }

    /** @return HasMany<VehicleAccessGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(VehicleAccessGrant::class);
    }

    /** @return BelongsTo<Workshop, $this> */
    public function createdByWorkshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'created_by_workshop_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function currentPlate(): ?VehiclePlate
    {
        /** @var VehiclePlate|null */
        return $this->plates()->whereNull('valid_to')->latest('valid_from')->first();
    }

    public function currentOwner(): ?User
    {
        return $this->currentOwnership?->user;
    }

    /**
     * Egalar soni (rad etilgan da'volar hisobga olinmaydi).
     */
    public function ownersCount(): int
    {
        return $this->ownerships()
            ->whereIn('status', [
                OwnershipStatus::PendingVerification->value,
                OwnershipStatus::Active->value,
                OwnershipStatus::Ended->value,
            ])
            ->distinct()
            ->count('user_id');
    }

    public function isUnclaimed(): bool
    {
        return $this->status === VehicleStatus::Unclaimed;
    }

    /**
     * @param  Builder<Vehicle>  $query
     */
    public function scopeWhereVin(Builder $query, string $vin): void
    {
        $query->where('vin', $vin);
    }
}
