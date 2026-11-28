<?php

declare(strict_types=1);

namespace App\Enums;

enum TransferStatus: string
{
    case Initiated = 'initiated';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Initiated => 'Kutilmoqda',
            self::Accepted => 'Qabul qilingan',
            self::Declined => 'Rad etilgan',
            self::Cancelled => 'Bekor qilingan',
            self::Expired => 'Muddati o‘tgan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Initiated => 'warning',
            self::Accepted => 'success',
            self::Declined => 'danger',
            self::Cancelled => 'gray',
            self::Expired => 'gray',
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
