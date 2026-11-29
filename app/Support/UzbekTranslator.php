<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Translation\Translator;

/**
 * O'zbekcha matnlarda tutuq belgisi hamma joyda bir xil bo'lsin: o‘, g‘ (U+2018) — garaj va landing'dagidek.
 *
 * Panellardagi matnlar (bizniki ham, Filament'ning o'zbekcha tarjimalari ham) aralash yozilgan edi:
 * "ro'yxatdan" (ASCII ') va "ro‘yxatdan" (‘) bitta sahifada yonma-yon chiqardi (jamoa sinovida topilgan).
 * Kalitlar o'zgarmaydi — ruscha tarjima izlash buzilmaydi; faqat o'zbekcha CHIQISH matni tekislanadi.
 */
final class UzbekTranslator extends Translator
{
    /** o/O/g/G dan keyingi ' ʻ ’ ` → ‘ (so'z ichidagi tutuq; qo'shtirnoq ichidagi iboralarga tegmaydi). */
    public static function normalizeApostrophes(string $text): string
    {
        return preg_replace("/(?<=[oOgG])['ʻ’`](?=\\p{L})/u", '‘', $text) ?? $text;
    }

    /**
     * @param  string  $key
     * @param  array<string, mixed>  $replace
     * @param  string|null  $locale
     * @param  bool  $fallback
     * @return string|array<mixed>
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        if (($locale ?? $this->locale) !== 'uz') {
            return $line;
        }

        if (is_string($line)) {
            return self::normalizeApostrophes($line);
        }

        if (is_array($line)) {
            array_walk_recursive($line, static function (mixed &$value): void {
                if (is_string($value)) {
                    $value = self::normalizeApostrophes($value);
                }
            });
        }

        return $line;
    }
}
