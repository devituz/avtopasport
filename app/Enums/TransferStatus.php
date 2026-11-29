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
            self::Initiated => __('Kutilmoqda'),
            self::Accepted => __('Qabul qilingan'),
            self::Declined => __('Rad etilgan'),
            self::Cancelled => __('Bekor qilingan'),
            self::Expired => __('Muddati o‘tgan'),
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
