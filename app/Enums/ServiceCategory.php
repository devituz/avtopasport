<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceCategory: string
{
    case EngineOil = 'engine_oil';
    case Engine = 'engine';
    case Transmission = 'transmission';
    case Brakes = 'brakes';
    case Suspension = 'suspension';
    case Steering = 'steering';
    case Body = 'body';
    case Paint = 'paint';
    case Electrical = 'electrical';
    case Cooling = 'cooling';
    case Fuel = 'fuel';
    case Exhaust = 'exhaust';
    case Tires = 'tires';
    case Ac = 'ac';
    case Glass = 'glass';
    case Diagnostics = 'diagnostics';
    case Inspection = 'inspection';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EngineOil => __('Motor moyi'),
            self::Engine => __('Dvigatel'),
            self::Transmission => __('Uzatmalar qutisi'),
            self::Brakes => __('Tormoz tizimi'),
            self::Suspension => __('Osma (hodovoy)'),
            self::Steering => __('Rul boshqaruvi'),
            self::Body => __('Kuzov'),
            self::Paint => __('Bo‘yoq'),
            self::Electrical => __('Elektrika'),
            self::Cooling => __('Sovutish tizimi'),
            self::Fuel => __('Yoqilg‘i tizimi'),
            self::Exhaust => __('Chiqarish tizimi'),
            self::Tires => __('Shinalar'),
            self::Ac => __('Konditsioner'),
            self::Glass => __('Oynalar'),
            self::Diagnostics => __('Diagnostika'),
            self::Inspection => __('Texnik ko‘rik'),
            self::Other => __('Boshqa'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::EngineOil => 'gray',
            self::Engine => 'gray',
            self::Transmission => 'gray',
            self::Brakes => 'gray',
            self::Suspension => 'gray',
            self::Steering => 'gray',
            self::Body => 'gray',
            self::Paint => 'gray',
            self::Electrical => 'gray',
            self::Cooling => 'gray',
            self::Fuel => 'gray',
            self::Exhaust => 'gray',
            self::Tires => 'gray',
            self::Ac => 'gray',
            self::Glass => 'gray',
            self::Diagnostics => 'gray',
            self::Inspection => 'gray',
            self::Other => 'gray',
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
