<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Append-only audit jurnali, hash zanjiri bilan (FR-10):
 * hash = sha256(prev_hash . canonical_json(payload)).
 */
final class AuditLogger
{
    /** Postgres advisory lock kaliti (zanjir boshini ketma-ket yozish uchun). */
    private const ADVISORY_LOCK_KEY = 7_311_420_001;

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function log(string $action, Model $entity, ?array $old = null, ?array $new = null, ?User $actor = null): AuditLog
    {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $request = app()->runningInConsole() ? null : request();

        return DB::transaction(static function () use ($action, $entity, $old, $new, $actor, $request): AuditLog {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [self::ADVISORY_LOCK_KEY]);
            }

            /** @var AuditLog|null $last */
            $last = AuditLog::query()->orderByDesc('id')->lockForUpdate()->first();
            $prevHash = $last?->hash;

            $attributes = [
                'actor_user_id' => $actor?->getKey(),
                'entity_type' => $entity->getMorphClass(),
                'entity_id' => (int) $entity->getKey(),
                'action' => $action,
                'old_values' => self::normalizeValues($old),
                'new_values' => self::normalizeValues($new),
                'ip' => $request?->ip(),
                'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
                'created_at' => Carbon::now()->startOfSecond(),
            ];

            $attributes['prev_hash'] = $prevHash;
            $attributes['hash'] = self::computeHash($prevHash, $attributes);

            return AuditLog::query()->create($attributes);
        });
    }

    /**
     * Zanjirni tekshiradi. Xato bo'lmasa null, aks holda birinchi buzilgan yozuv id'si va sababi.
     *
     * @return array{id: int, reason: string}|null
     */
    public static function verify(?callable $progress = null): ?array
    {
        $expectedPrev = null;
        $broken = null;

        AuditLog::query()->orderBy('id')->chunkById(500, static function ($logs) use (&$expectedPrev, &$broken, $progress): bool {
            /** @var AuditLog $log */
            foreach ($logs as $log) {
                if ($log->prev_hash !== $expectedPrev) {
                    $broken = ['id' => (int) $log->id, 'reason' => 'prev_hash oldingi yozuv hash\'iga mos emas'];

                    return false;
                }

                $hash = self::computeHash($log->prev_hash, [
                    'actor_user_id' => $log->actor_user_id,
                    'entity_type' => $log->entity_type,
                    'entity_id' => $log->entity_id,
                    'action' => $log->action,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'ip' => $log->ip,
                    'user_agent' => $log->user_agent,
                    'created_at' => $log->created_at,
                ]);

                if (! hash_equals($log->hash, $hash)) {
                    $broken = ['id' => (int) $log->id, 'reason' => 'hash mazmunga mos emas (yozuv o\'zgartirilgan)'];

                    return false;
                }

                $expectedPrev = $log->hash;

                if ($progress !== null) {
                    $progress($log);
                }
            }

            return true;
        });

        return $broken;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function computeHash(?string $prevHash, array $attributes): string
    {
        $createdAt = $attributes['created_at'] ?? null;

        $payload = [
            'actor_user_id' => $attributes['actor_user_id'] !== null ? (int) $attributes['actor_user_id'] : null,
            'entity_type' => (string) $attributes['entity_type'],
            'entity_id' => (int) $attributes['entity_id'],
            'action' => (string) $attributes['action'],
            'old_values' => $attributes['old_values'] ?? null,
            'new_values' => $attributes['new_values'] ?? null,
            'ip' => $attributes['ip'] ?? null,
            'user_agent' => $attributes['user_agent'] ?? null,
            // Vaqt mintaqasi va DB formatidan mustaqil bo'lishi uchun unix timestamp.
            'created_at' => $createdAt instanceof \DateTimeInterface ? $createdAt->getTimestamp() : null,
        ];

        return hash('sha256', ($prevHash ?? '').self::canonicalJson($payload));
    }

    /**
     * Enum, sana va obyektlarni JSON skalyarlarga aylantiradi — saqlangan va hash'langan qiymat bir xil bo'lsin.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private static function normalizeValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        try {
            /** @var array<string, mixed> */
            return json_decode(json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['_error' => 'serializatsiya qilib bo\'lmadi'];
        }
    }

    /**
     * Kalitlar tartibidan mustaqil JSON (Postgres jsonb kalitlarni qayta tartiblaydi).
     */
    private static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortRecursive($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::sortRecursive($item);
        }

        return $value;
    }
}
