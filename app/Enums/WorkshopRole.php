<?php

declare(strict_types=1);

namespace App\Enums;

enum WorkshopRole: string
{
    case Admin = 'admin';
    case Mechanic = 'mechanic';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Mechanic => __('Usta'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'success',
            self::Mechanic => 'info',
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
