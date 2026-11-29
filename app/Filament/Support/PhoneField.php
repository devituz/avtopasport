<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\PhoneNormalizer;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Panellardagi telefon maydoni — hamma joyda bir xil (login, ustaxona profili, xodim taklifi).
 *
 * - Yozish paytida maydonga TEGILMAYDI: maska yo'q, kursor sakramaydi, raqamni o'rtadan bemalol tuzatish mumkin.
 *   (Maska + "998" ni avtomatik kesish garajda "99 8xx" raqamlarini buzgan edi.)
 * - Istalgan ko'rinish qabul qilinadi: "+998 (90) 123-45-67", "901234567", Telegram NBSP, tab — tekshiruvni
 *   PhoneNormalizer qiladi (Filament tel() o'z qattiq regex'i bilan bularni rad etardi).
 * - Maydondan chiqqanda va tahrirlash formasi ochilganda raqam yagona "+998 90 123 45 67" ko'rinishiga keladi.
 */
final class PhoneField
{
    public static function make(string $name = 'phone'): TextInput
    {
        return TextInput::make($name)
            ->tel()
            ->telRegex('/^[\s\S]*$/u')
            ->placeholder('+998 90 123 45 67')
            ->autocomplete('tel')
            ->extraInputAttributes(['inputmode' => 'tel'])
            ->formatStateUsing(static fn (?string $state): ?string => self::pretty($state))
            ->live(onBlur: true)
            ->afterStateUpdated(static function (?string $state, Set $set) use ($name): void {
                $pretty = self::pretty($state);

                if ($pretty !== $state) {
                    $set($name, $pretty);
                }
            });
    }

    /** To'g'ri raqam — "+998 90 123 45 67"; noto'g'ri yoki bo'sh — o'zgarishsiz (xato xabari foydalanuvchi yozganini ko'rsatsin). */
    private static function pretty(?string $state): ?string
    {
        return $state !== null && PhoneNormalizer::isValid($state) ? PhoneNormalizer::display($state) : $state;
    }
}
