<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * Nusxa-joylashtirishga chidamli parol: Telegram/eslatmadan nusxalangan parol oxiriga probel yoki yangi qator
 * ilashib qoladi. Laravel parolni ataylab kesmaydi (TrimStrings istisnosi) — shuning uchun:
 *   1) avval parol AYNAN o'zi tekshiriladi (ichida/chetida probel bo'lgan parollar buzilmaydi);
 *   2) mos kelmasa va chetida bo'shliq bo'lsa — chetdagi bo'shliqlarsiz varianti tekshiriladi.
 * Qo'shimcha xesh tekshiruvi faqat muvaffaqiyatsiz va bo'shliqli holatda bo'ladi.
 */
final class PasteTolerantPassword
{
    public static function resolve(string $phone, #[SensitiveParameter] string $password): string
    {
        $trimmed = preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', $password) ?? $password;

        if ($trimmed === $password || $trimmed === '') {
            return $password;
        }

        $hash = User::query()->where('phone', $phone)->value('password');

        if (! is_string($hash) || Hash::check($password, $hash)) {
            return $password;
        }

        return Hash::check($trimmed, $hash) ? $trimmed : $password;
    }
}
