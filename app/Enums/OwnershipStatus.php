<?php

declare(strict_types=1);

namespace App\Enums;

enum OwnershipStatus: string
{
    case PendingVerification = 'pending_verification';
    case Active = 'active';
    case Rejected = 'rejected';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::PendingVerification => __('Tasdiq kutilmoqda'),
            self::Active => __('Faol'),
            self::Rejected => __('Rad etilgan'),
            self::Ended => __('Tugagan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PendingVerification => 'warning',
            self::Active => 'success',
            self::Rejected => 'danger',
            self::Ended => 'gray',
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
