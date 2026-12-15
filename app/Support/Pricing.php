<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Narxlar (so'm) va to'lov rekvizitlari — super admin «Narxlar» sahifasida o'zgartiradi.
 *  - bank_report: bank / lizing / sug'urta uchun 1 VIN = 1 hisobot;
 *  - premium: xaridor uchun Premium hisobot (PDF sertifikat, 30 kunlik havola).
 * Pilot — narxlar 0 (bepul). Ustaxona va mashina egasi uchun xizmat doim bepul.
 */
final class Pricing
{
    public const MAX = 100_000_000;

    /** To'langandan keyin havola necha soat ochiq turadi (standart). */
    public const DEFAULT_ACCESS_HOURS = 24;

    /** Narx kalitlari. */
    public const PRICE_KEYS = ['bank_report', 'premium'];

    /** Rekvizit kalitlari (hisob-faktura / bank o'tkazmasi va Payme). */
    public const PAYMENT_KEYS = ['recipient', 'inn', 'bank_name', 'mfo', 'account', 'payme_merchant_id', 'click_service_id', 'click_merchant_id'];

    private const CACHE_KEY = 'settings.pricing.v2';

    /**
     * @return array{bank_report: int, premium: int}
     */
    public static function all(): array
    {
        $s = self::load();

        return [
            'bank_report' => (int) ($s['price.bank_report'] ?? 0),
            'premium' => (int) ($s['price.premium'] ?? 0),
        ];
    }

    /** To'lovdan keyin tarix necha soat ochiq (super admin belgilaydi). */
    public static function accessHours(): int
    {
        $hours = (int) (self::load()['price.access_hours'] ?? self::DEFAULT_ACCESS_HOURS);

        return max(1, min(24 * 365, $hours));
    }

    public static function price(string $type): int
    {
        return self::all()[$type === 'premium' ? 'premium' : 'bank_report'];
    }

    /**
     * @return array{recipient: ?string, inn: ?string, bank_name: ?string, mfo: ?string, account: ?string, payme_merchant_id: ?string, click_service_id: ?string, click_merchant_id: ?string}
     */
    public static function payment(): array
    {
        $s = self::load();
        $out = [];
        foreach (self::PAYMENT_KEYS as $key) {
            $value = trim((string) ($s['pay.'.$key] ?? ''));
            $out[$key] = $value === '' ? null : $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data  narx va rekvizit kalitlari (form holati)
     */
    public static function save(array $data): void
    {
        $now = now();
        $rows = [];

        foreach (self::PRICE_KEYS as $key) {
            $rows['price.'.$key] = (string) max(0, min(self::MAX, (int) ($data[$key] ?? 0)));
        }

        $rows['price.access_hours'] = (string) max(1, min(24 * 365, (int) ($data['access_hours'] ?? self::DEFAULT_ACCESS_HOURS)));

        foreach (self::PAYMENT_KEYS as $key) {
            $rows['pay.'.$key] = mb_substr(trim((string) ($data[$key] ?? '')), 0, 255);
        }

        foreach ($rows as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => $now, 'created_at' => $now]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Payme checkout havolasi (merchant ID kiritilgan va summa > 0 bo'lsa). To'lov tushganini admin belgilaydi.
     */
    public static function paymeUrl(string $orderId, int $amount): ?string
    {
        $merchant = self::payment()['payme_merchant_id'];

        if ($merchant === null || $amount <= 0) {
            return null;
        }

        return 'https://checkout.paycom.uz/'.base64_encode("m={$merchant};ac.order_id={$orderId};a=".($amount * 100));
    }

    /**
     * Click checkout havolasi (service va merchant ID kiritilgan va summa > 0 bo'lsa).
     */
    public static function clickUrl(string $orderId, int $amount): ?string
    {
        $p = self::payment();

        if ($p['click_service_id'] === null || $p['click_merchant_id'] === null || $amount <= 0) {
            return null;
        }

        return 'https://my.click.uz/services/pay?'.http_build_query([
            'service_id' => $p['click_service_id'],
            'merchant_id' => $p['click_merchant_id'],
            'amount' => $amount,
            'transaction_param' => $orderId,
        ]);
    }

    /**
     * @return array<string, string|null>
     */
    private static function load(): array
    {
        /** @var array<string, string|null> */
        return Cache::remember(self::CACHE_KEY, 3600, static fn (): array => DB::table('settings')->pluck('value', 'key')->all());
    }
}
