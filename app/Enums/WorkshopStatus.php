<?php

declare(strict_types=1);

namespace App\Enums;

enum WorkshopStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Suspended = 'suspended';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Tasdiq kutilmoqda',
            self::Verified => 'Tasdiqlangan',
            self::Suspended => 'To‘xtatilgan',
            self::Blocked => 'Bloklangan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Verified => 'success',
            self::Suspended => 'gray',
            self::Blocked => 'danger',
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
