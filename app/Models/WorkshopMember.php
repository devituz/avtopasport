<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkshopRole;
use Database\Factories\WorkshopMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $workshop_id
 * @property int|null $user_id
 * @property WorkshopRole $role
 * @property bool $active
 */
final class WorkshopMember extends Model
{
    /** @use HasFactory<WorkshopMemberFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'workshop_id',
        'user_id',
        'invited_phone',
        'role',
        'active',
        'invited_by',
        'joined_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => WorkshopRole::class,
            'active' => 'boolean',
            'joined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Workshop, $this> */
    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === WorkshopRole::Admin;
    }

    /**
     * Taklif hali qabul qilinmagan (foydalanuvchi ro'yxatdan o'tmagan).
     */
    public function isPendingInvite(): bool
    {
        return $this->user_id === null;
    }
}
