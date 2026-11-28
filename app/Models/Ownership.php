<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OwnershipStatus;
use Database\Factories\OwnershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $vehicle_id
 * @property int $user_id
 * @property OwnershipStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property string|null $verification_doc_path
 * @property string|null $rejection_reason
 */
final class Ownership extends Model
{
    /** @use HasFactory<OwnershipFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'vehicle_id',
        'user_id',
        'status',
        'started_at',
        'ended_at',
        'verification_doc_path',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OwnershipStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Joriy (tugamagan va rad etilmagan) egalik.
     */
    public function isCurrent(): bool
    {
        return $this->ended_at === null
            && in_array($this->status, [OwnershipStatus::PendingVerification, OwnershipStatus::Active], true);
    }
}
