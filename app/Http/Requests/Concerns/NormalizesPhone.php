<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Support\PhoneNormalizer;
use Closure;

/**
 * Telefon maydonini "+998XXXXXXXXX" ko'rinishiga keltiradi (noto'g'ri bo'lsa — o'z holicha qoldiradi, validatsiya ushlaydi).
 */
trait NormalizesPhone
{
    protected function normalizePhoneField(string $field = 'phone'): void
    {
        $value = $this->input($field);

        if (is_string($value) && PhoneNormalizer::isValid($value)) {
            $this->merge([$field => PhoneNormalizer::normalize($value)]);
        }
    }

    protected function phoneRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! PhoneNormalizer::isValid($value)) {
                $fail(__("Telefon raqami noto'g'ri. Format: +998 90 123 45 67"));
            }
        };
    }
}
