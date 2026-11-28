<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkshopStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\WorkshopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property WorkshopStatus $status
 */
final class Workshop extends Model
{
    /** @use HasFactory<WorkshopFactory> */
    use HasFactory;

    use HasPublicId;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'stir',
        'address',
        'city',
        'phone',
        'lat',
        'lng',
        'status',
        'verified_at',
        'verified_by',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkshopStatus::class,
            'verified_at' => 'datetime',
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
        ];
    }

    /** @return HasMany<WorkshopMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(WorkshopMember::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workshop_members')
            ->withPivot(['id', 'role', 'active', 'joined_at'])
            ->withTimestamps();
    }

    /** @return HasMany<ServiceVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Yangi tashrif yarata oladimi (pending yoki verified).
     */
    public function isOperational(): bool
    {
        return in_array($this->status, [WorkshopStatus::Pending, WorkshopStatus::Verified], true);
    }

    public function isVerified(): bool
    {
        return $this->status === WorkshopStatus::Verified;
    }
}
