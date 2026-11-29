<?php

declare(strict_types=1);

namespace App\Enums;

enum TrustLevel: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => __('Yuqori ishonch'),
            self::Medium => __('O‘rtacha ishonch'),
            self::Low => __('Past ishonch'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::High => 'success',
            self::Medium => 'warning',
            self::Low => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
