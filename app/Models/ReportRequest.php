<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportRequestStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pullik hisobot so'rovi (bank / Premium). Narx so'rov paytida qotiriladi.
 *
 * @property int $id
 * @property string $public_id
 * @property string $type
 * @property string $vin
 * @property int|null $vehicle_id
 * @property string|null $organization
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $channel
 * @property string|null $purpose
 * @property int $amount
 * @property ReportRequestStatus $status
 * @property string|null $admin_note
 * @property int|null $share_link_id
 * @property Carbon|null $paid_at
 * @property Carbon|null $access_until
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
final class ReportRequest extends Model
{
    use HasPublicId;

    public const TYPE_BANK = 'bank';

    public const TYPE_PREMIUM = 'premium';

    public const PURPOSES = ['loan', 'leasing', 'insurance', 'other'];

    protected $fillable = ['type', 'vin', 'vehicle_id', 'share_link_id', 'organization', 'contact_name', 'phone', 'channel', 'purpose', 'amount', 'status', 'admin_note', 'paid_at', 'access_until', 'sent_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => ReportRequestStatus::class,
            'paid_at' => 'datetime',
            'access_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<ShareLink, $this>
     */
    public function shareLink(): BelongsTo
    {
        return $this->belongsTo(ShareLink::class);
    }

    public function typeLabel(): string
    {
        return $this->type === self::TYPE_PREMIUM ? __('Tarixni ochish (havola)') : __('Bank, lizing, sug‘urta');
    }

    public static function purposeLabel(?string $purpose): string
    {
        return match ($purpose) {
            'loan' => __('Kredit garovi'),
            'leasing' => __('Lizing'),
            'insurance' => __('Sug‘urta'),
            'other' => __('Boshqa'),
            default => '—',
        };
    }
}
