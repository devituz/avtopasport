<?php

declare(strict_types=1);

namespace App\Enums;

enum EvidenceType: string
{
    case Photo = 'photo';
    case Receipt = 'receipt';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Photo => __('Surat'),
            self::Receipt => __('Chek'),
            self::Document => __('Hujjat'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Photo => 'info',
            self::Receipt => 'gray',
            self::Document => 'gray',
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
