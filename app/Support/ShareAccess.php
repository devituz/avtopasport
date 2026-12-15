<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ReportRequestStatus;
use App\Models\ReportRequest;
use App\Models\ShareLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Pullik havola: to'lov qilgan brauzer (shifrlangan cookie'dagi so'rov ID'lari) tarixni `access_until` gacha ko'radi.
 */
final class ShareAccess
{
    public const COOKIE = 'ap_paid';

    public static function locked(ShareLink $link, Request $request): bool
    {
        if (Pricing::price(ReportRequest::TYPE_PREMIUM) <= 0 && Pricing::price(ReportRequest::TYPE_BANK) <= 0) {
            return false;
        }

        $ids = self::ids($request);

        if ($ids === []) {
            return true;
        }

        return ! ReportRequest::query()
            ->whereIn('public_id', $ids)
            ->where('share_link_id', $link->getKey())
            ->whereIn('status', [ReportRequestStatus::Paid->value, ReportRequestStatus::Sent->value])
            ->where('access_until', '>', now())
            ->exists();
    }

    public static function remember(Request $request, ReportRequest $report): void
    {
        $ids = array_slice(array_values(array_unique([...self::ids($request), $report->public_id])), -20);
        Cookie::queue(self::COOKIE, (string) json_encode($ids), 60 * 24 * 365);
    }

    /**
     * @return list<string>
     */
    private static function ids(Request $request): array
    {
        $raw = json_decode((string) $request->cookie(self::COOKIE, '[]'), true);

        return is_array($raw) ? array_values(array_filter($raw, static fn (mixed $v): bool => is_string($v) && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $v) === 1)) : [];
    }
}
