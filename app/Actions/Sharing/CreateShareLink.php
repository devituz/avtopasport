<?php

declare(strict_types=1);

namespace App\Actions\Sharing;

use App\Exceptions\DomainException;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Xaridor uchun havola (FR-7): token 32 bayt base64url, bazada faqat SHA-256. Ochiq token faqat shu yerda qaytadi.
 */
final class CreateShareLink
{
    /** @var list<int> */
    public const ALLOWED_DAYS = [1, 3, 7, 30, 365];

    /** Egasi muddat tanlamaydi: havola o'chirilguncha (1 yil) turadi, ko'rish vaqtini admin («Narxlar» → soat) belgilaydi. */
    public const DEFAULT_DAYS = 365;

    /**
     * @return array{link: ShareLink, token: string}
     */
    public function handle(User $owner, Vehicle $v, ?int $days = null, ?string $label = null): array
    {
        $days ??= self::DEFAULT_DAYS;

        if (! in_array($days, self::ALLOWED_DAYS, true)) {
            throw new DomainException(__("Muddat noto'g'ri."));
        }

        $label = $label !== null ? trim($label) : null;
        $label = $label === '' ? null : ($label !== null ? mb_substr($label, 0, 100) : null);

        return DB::transaction(static function () use ($owner, $v, $days, $label): array {
            if ($v->currentOwner()?->getKey() !== $owner->getKey()) {
                throw new DomainException(__('Faqat mashinaning joriy egasi havola yarata oladi.'));
            }

            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

            $link = ShareLink::query()->create([
                'vehicle_id' => $v->getKey(),
                'created_by_user_id' => $owner->getKey(),
                'label' => $label,
                'token_hash' => ShareLink::hashToken($token),
                'expires_at' => now()->addDays($days),
                'view_count' => 0,
            ]);

            AuditLogger::log('share_link.created', $link, null, [
                'vehicle_id' => $v->getKey(),
                'label' => $label,
                'days' => $days,
                'expires_at' => $link->expires_at,
            ], $owner);

            return ['link' => $link, 'token' => $token];
        });
    }
}
