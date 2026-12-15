<?php

declare(strict_types=1);

namespace App\Enums;

enum ReportRequestStatus: string
{
    case New = 'new';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => __('Yangi (bepul)'),
            self::AwaitingPayment => __('To‘lov kutilmoqda'),
            self::Paid => __('To‘landi'),
            self::Sent => __('Hisobot yuborildi'),
            self::Cancelled => __('Bekor qilindi'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::AwaitingPayment => 'warning',
            self::Paid => 'success',
            self::Sent => 'gray',
            self::Cancelled => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
