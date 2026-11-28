<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransferStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\OwnershipTransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property string $to_phone
 * @property TransferStatus $status
 * @property Carbon $expires_at
 */
final class OwnershipTransfer extends Model
{
    /** @use HasFactory<OwnershipTransferFactory> */
    use HasFactory;

    use HasPublicId;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'vehicle_id',
        'from_user_id',
        'to_phone',
        'to_user_id',
        'status',
        'expires_at',
        'decided_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Hali qaror qilinmagan va muddati o'tmagan.
     */
    public function isPending(): bool
    {
        return $this->status === TransferStatus::Initiated && ! $this->isExpired();
    }

    /**
     * Qabul qiluvchiga ishonish mumkinmi: taklif yuborilganda u allaqachon ro'yxatdan o'tgan
     * (to_user_id) yoki telefoni tasdiqlangan. OTP (P2) bo'lmaguncha taklifdan keyin shu raqam
     * bilan ro'yxatdan o'tgan begona odam mashinani o'ziga olmasligi uchun.
     */
    public function recipientIsTrusted(User $user): bool
    {
        $toUserId = $this->getAttribute('to_user_id');

        if ($toUserId !== null) {
            return (int) $toUserId === (int) $user->getKey();
        }

        return $user->getAttribute('phone_verified_at') !== null;
    }
}
