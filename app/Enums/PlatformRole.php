<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformRole: string
{
    case User = 'user';
    case Moderator = 'moderator';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::User => __('Foydalanuvchi'),
            self::Moderator => __('Moderator'),
            self::SuperAdmin => __('Super admin'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::User => 'gray',
            self::Moderator => 'info',
            self::SuperAdmin => 'danger',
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
