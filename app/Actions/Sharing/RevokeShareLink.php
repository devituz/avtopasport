<?php

declare(strict_types=1);

namespace App\Actions\Sharing;

use App\Exceptions\DomainException;
use App\Models\ShareLink;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

final class RevokeShareLink
{
    public function handle(User $owner, ShareLink $l): ShareLink
    {
        return DB::transaction(static function () use ($owner, $l): ShareLink {
            /** @var ShareLink $link */
            $link = ShareLink::query()->whereKey($l->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $link->getAttribute('created_by_user_id') !== (int) $owner->getKey()) {
                throw new DomainException(__('Faqat havolani yaratgan ega uni bekor qila oladi.'));
            }

            if ($link->isRevoked()) {
                throw new DomainException(__('Havola allaqachon bekor qilingan.'));
            }

            $link->update(['revoked_at' => now()]);

            AuditLogger::log('share_link.revoked', $link, ['revoked_at' => null], ['revoked_at' => $link->revoked_at], $owner);

            $l->setRawAttributes($link->getAttributes(), true);

            return $link;
        });
    }
}
