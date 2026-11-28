<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VehicleAccessGrantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $vehicle_id
 * @property int|null $workshop_id
 * @property string|null $code_hash
 * @property Carbon|null $code_expires_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $redeemed_at
 * @property Carbon|null $revoked_at
 */
final class VehicleAccessGrant extends Model
{
    /** @use HasFactory<VehicleAccessGrantFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'vehicle_id',
        'workshop_id',
        'granted_by_user_id',
        'code_hash',
        'code_expires_at',
        'expires_at',
        'redeemed_at',
        'revoked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'code_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code_expires_at' => 'datetime',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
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
    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    /**
     * Ustaxonaga berilgan, bekor qilinmagan va muddati o'tmagan grant.
     */
    public function isActive(): bool
    {
        return $this->workshop_id !== null
            && $this->redeemed_at !== null
            && $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /**
     * Kod hali ishlatilmagan va amal qiladi.
     */
    public function isCodeUsable(): bool
    {
        return $this->code_hash !== null
            && $this->redeemed_at === null
            && $this->revoked_at === null
            && $this->code_expires_at !== null
            && $this->code_expires_at->isFuture();
    }

    /**
     * @param  Builder<VehicleAccessGrant>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('workshop_id')
            ->whereNotNull('redeemed_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }
}
