<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarix sahifasidan ustaxona bilan bog'lanish (qo'ng'iroq / xarita) — «mijoz olib keladi» o'lchovi.
 *
 * @property int $id
 * @property int $workshop_id
 * @property string $channel
 * @property string $source
 * @property string $visitor_hash
 * @property Carbon $created_at
 */
final class WorkshopContactClick extends Model
{
    public const CHANNELS = ['call', 'map'];

    public const SOURCES = ['share', 'garage'];

    /** Bir odamning shu ustaxona/kanal bo'yicha takroriy bosishi shu oraliqda bitta sanaladi. */
    public const DEDUP_MINUTES = 60;

    public const UPDATED_AT = null;

    protected $fillable = ['workshop_id', 'channel', 'source', 'visitor_hash'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Workshop, $this>
     */
    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }
}
