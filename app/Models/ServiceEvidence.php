<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvidenceType;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\Concerns\HasPublicId;
use Database\Factories\ServiceEvidenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $public_id
 * @property int $service_visit_id
 * @property EvidenceType $type
 * @property string $disk
 * @property string $path
 * @property string $sha256
 */
final class ServiceEvidence extends Model
{
    /** @use HasFactory<ServiceEvidenceFactory> */
    use HasFactory;
    use HasPublicId;

    protected $table = 'service_evidence';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_visit_id',
        'type',
        'disk',
        'path',
        'original_name',
        'mime',
        'size',
        'sha256',
        'uploaded_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EvidenceType::class,
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Dalil `submitted` gacha qo'shilishi mumkin; o'zgartirish/o'chirish faqat `draft`da.
        static::creating(static function (ServiceEvidence $evidence): void {
            $status = ServiceVisit::query()->toBase()->where('id', $evidence->service_visit_id)->value('status');

            if ($status !== null && ! in_array($status, [VisitStatus::Draft->value, VisitStatus::Submitted->value], true)) {
                throw new DomainException("Tasdiqlangan tashrifga dalil qo'shib bo'lmaydi.");
            }
        });

        $guard = static function (ServiceEvidence $evidence): void {
            $status = ServiceVisit::query()->toBase()->where('id', $evidence->getOriginal('service_visit_id'))->value('status');

            if ($status !== null && $status !== VisitStatus::Draft->value) {
                throw new DomainException("Yuborilgan tashrif dalilini o'zgartirib bo'lmaydi.");
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->getAttribute('mime'), 'image/');
    }
}
