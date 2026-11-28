<?php

declare(strict_types=1);

namespace App\Enums;

enum DisputeStatus: string
{
    case Open = 'open';
    case WorkshopResponded = 'workshop_responded';
    case Upheld = 'upheld';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Ochiq',
            self::WorkshopResponded => 'Ustaxona javob berdi',
            self::Upheld => 'Qanoatlantirildi',
            self::Rejected => 'Rad etildi',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'danger',
            self::WorkshopResponded => 'warning',
            self::Upheld => 'info',
            self::Rejected => 'success',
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
