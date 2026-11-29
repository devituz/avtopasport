<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceAction: string
{
    case Inspected = 'inspected';
    case Repaired = 'repaired';
    case Replaced = 'replaced';
    case Installed = 'installed';
    case Adjusted = 'adjusted';

    public function label(): string
    {
        return match ($this) {
            self::Inspected => __('Tekshirildi'),
            self::Repaired => __('Ta‘mirlandi'),
            self::Replaced => __('Almashtirildi'),
            self::Installed => __('O‘rnatildi'),
            self::Adjusted => __('Sozlandi'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Inspected => 'info',
            self::Repaired => 'warning',
            self::Replaced => 'success',
            self::Installed => 'success',
            self::Adjusted => 'info',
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
