<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\PhoneNormalizer;
use Closure;
use Filament\Forms\Components\TextInput;

/**
 * Panellardagi telefon maydoni — hamma joyda bir xil (login, ustaxona profili, xodim taklifi).
 *
 * - Yozish paytida maydonga TEGILMAYDI: maska yo'q, kursor sakramaydi, raqamni o'rtadan bemalol tuzatish mumkin.
 *   (Maska + "998" ni avtomatik kesish garajda "99 8xx" raqamlarini buzgan edi.)
 * - Istalgan ko'rinish qabul qilinadi: "+998 (90) 123-45-67", "901234567", Telegram NBSP, tab — tekshiruvni
 *   PhoneNormalizer qiladi (Filament tel() o'z qattiq regex'i bilan bularni rad etardi).
 * - Maydondan chiqqanda raqam "+998 90 123 45 67" ko'rinishiga keladi — BRAUZERNING O'ZIDA (Alpine), serverga
 *   so'rovsiz. live(onBlur) so'rovi parol yozilayotgan paytda qaytib, parol maydonini bo'shatib yuborardi (E2E ushladi).
 * - Tahrirlash formasi ochilganda saqlangan raqam ham shu ko'rinishda.
 */
final class PhoneField
{
    /** PhoneNormalizer::display() ning JS nusxasi: faqat to'g'ri raqam formatlanadi, qolgani tegilmaydi. */
    private const FORMAT_ON_BLUR = <<<'JS'
        (() => {
            let d = $el.value.replace(/\D/g, '');
            if (d.length === 9) d = '998' + d;
            if (! /^998\d{9}$/.test(d)) return;
            const pretty = '+' + d.slice(0, 3) + ' ' + d.slice(3, 5) + ' ' + d.slice(5, 8) + ' ' + d.slice(8, 10) + ' ' + d.slice(10, 12);
            if ($el.value !== pretty) { $el.value = pretty; $el.dispatchEvent(new Event('input', { bubbles: true })); }
        })()
        JS;

    public static function make(string $name = 'phone'): TextInput
    {
        return TextInput::make($name)
            ->tel()
            ->telRegex('/^[\s\S]*$/u')
            ->placeholder('+998 90 123 45 67')
            ->autocomplete('tel')
            ->extraInputAttributes(['inputmode' => 'tel', 'x-on:blur' => self::FORMAT_ON_BLUR])
            // Maydon ostida aniq xato (boshqa maydonlar xatosi bilan birga ko'rinadi), saqlash bosqichini kutmasdan.
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && ! PhoneNormalizer::isValid((string) $value)) {
                    $fail(__("Telefon raqami noto'g'ri. Namuna: +998 90 123 45 67"));
                }
            })
            ->formatStateUsing(static fn (?string $state): ?string => $state !== null && PhoneNormalizer::isValid($state)
                ? PhoneNormalizer::display($state)
                : $state);
    }
}
