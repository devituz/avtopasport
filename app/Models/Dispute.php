<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DisputeStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\DisputeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $public_id
 * @property int $service_visit_id
 * @property string $reason
 * @property DisputeStatus $status
 */
final class Dispute extends Model
{
    /** @use HasFactory<DisputeFactory> */
    use HasFactory;

    use HasPublicId;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_visit_id',
        'opened_by_user_id',
        'reason',
        'workshop_response',
        'resolution_note',
        'status',
        'resolved_by_user_id',
        'resolved_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * Hali hal qilinmagan (open yoki workshop_responded).
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [DisputeStatus::Open, DisputeStatus::WorkshopResponded], true);
    }
}
