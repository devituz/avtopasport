<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Lokal avatar: initsiallar yozilgan SVG `data:` URI ko'rinishida.
 * Standart UiAvatarsProvider foydalanuvchi/ustaxona initsiallarini ui-avatars.com ga yuboradi (maxfiylik)
 * va CSP `img-src 'self' data: blob:` ni buzadi — bu provayder hech qanday tashqi so'rov qilmaydi.
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    private const BACKGROUNDS = [
        'admin' => '#4f46e5', // indigo-600
        'workshop' => '#059669', // emerald-600
    ];

    public function get(Model|Authenticatable $record): string
    {
        $initials = self::initials(Filament::getNameForDefaultAvatar($record));
        $background = self::BACKGROUNDS[Filament::getCurrentPanel()?->getId() ?? ''] ?? self::BACKGROUNDS['workshop'];
        $fontSize = mb_strlen($initials) > 1 ? 26 : 30;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            .'<rect width="64" height="64" fill="'.$background.'"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" fill="#ffffff" '
            .'font-family="Inter,ui-sans-serif,system-ui,sans-serif" font-size="'.$fontSize.'" font-weight="600">'
            .htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Ismning birinchi va oxirgi so'zidan bittadan harf ("Aziz Karimov" → "AK", "Turbo Servis MChJ" → "TM").
     */
    public static function initials(string $name): string
    {
        $letters = [];

        foreach (preg_split('/\s+/u', trim($name)) ?: [] as $segment) {
            // Boshidagi tinish belgilari ("[SYSTEM] Admin", "«Turbo»") initsialga tushmasin.
            $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment) ?? '';

            if ($clean !== '') {
                $letters[] = mb_strtoupper(mb_substr($clean, 0, 1));
            }
        }

        if ($letters === []) {
            return '?';
        }

        return count($letters) === 1 ? $letters[0] : $letters[0].$letters[count($letters) - 1];
    }
}
