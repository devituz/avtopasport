<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Qoralama'),
            self::Submitted => __('Yuborilgan'),
            self::Confirmed => __('Tasdiqlangan'),
            self::Disputed => __('E‘tiroz bildirilgan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'warning',
            self::Confirmed => 'success',
            self::Disputed => 'danger',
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

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted],
            self::Submitted => [self::Confirmed, self::Draft],
            self::Confirmed => [self::Disputed],
            self::Disputed => [self::Confirmed],
        };
    }

    public function isImmutable(): bool
    {
        return $this === self::Confirmed || $this === self::Disputed;
    }
}
