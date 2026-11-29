<?php

declare(strict_types=1);

namespace App\Enums;

enum VehicleStatus: string
{
    case Unclaimed = 'unclaimed';
    case Claimed = 'claimed';
    case Verified = 'verified';

    public function label(): string
    {
        return match ($this) {
            self::Unclaimed => __('Egasiz'),
            self::Claimed => __('Biriktirilgan'),
            self::Verified => __('Tasdiqlangan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unclaimed => 'gray',
            self::Claimed => 'info',
            self::Verified => 'success',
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
