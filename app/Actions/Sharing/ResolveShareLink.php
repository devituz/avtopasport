<?php

declare(strict_types=1);

namespace App\Actions\Sharing;

use App\Enums\OwnershipStatus;
use App\Models\Ownership;
use App\Models\ShareLink;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Ochiq token bo'yicha havolani topadi: yo'q → 404, bekor qilingan/muddati o'tgan → 410.
 * view_count va last_viewed_at yangilanadi. Ko'rish holat o'zgarishi emas — audit yozilmaydi.
 */
final class ResolveShareLink
{
    public function handle(string $token): ShareLink
    {
        $token = trim($token);

        if ($token === '' || strlen($token) > 128 || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            throw new NotFoundHttpException(__('Havola topilmadi.'));
        }

        /** @var ShareLink|null $link */
        $link = ShareLink::query()->where('token_hash', ShareLink::hashToken($token))->first();

        if ($link === null) {
            throw new NotFoundHttpException(__('Havola topilmadi.'));
        }

        if (! $link->isActive() || ! self::creatorIsCurrentOwner($link)) {
            throw new HttpException(410, __('Havola bekor qilingan yoki muddati o\'tgan.'));
        }

        $now = now();

        ShareLink::query()->whereKey($link->getKey())->update([
            'view_count' => DB::raw('view_count + 1'),
            'last_viewed_at' => $now,
        ]);

        $link->forceFill([
            'view_count' => $link->view_count + 1,
            'last_viewed_at' => $now,
        ])->syncOriginal();

        return $link;
    }

    /**
     * Ikkinchi himoya qatlami (FR-3.5): havolani yaratgan odam endi joriy ega bo'lmasa, havola ishlamaydi.
     */
    private static function creatorIsCurrentOwner(ShareLink $link): bool
    {
        return Ownership::query()
            ->where('vehicle_id', $link->vehicle_id)
            ->where('user_id', $link->getAttribute('created_by_user_id'))
            ->whereNull('ended_at')
            ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value])
            ->exists();
    }
}
