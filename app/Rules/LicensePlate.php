<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\PlateNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Davlat raqami formati (Inertia formalari va Filament ustaxona paneli uchun umumiy qoida).
 * Qiymat avval PlateNormalizer bilan normallashtiriladi; lotin bo'lmagan harf jim tashlanmaydi — xato beriladi.
 */
final class LicensePlate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PlateNormalizer::isValid(PlateNormalizer::normalize($value))) {
            $fail(PlateNormalizer::formatMessage());
        }
    }
}
