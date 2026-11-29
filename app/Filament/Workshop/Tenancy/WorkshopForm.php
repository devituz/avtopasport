<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Tenancy;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/**
 * Ustaxona ro'yxatdan o'tkazish va profil formasi uchun umumiy maydonlar.
 */
final class WorkshopForm
{
    /**
     * @return list<Section>
     */
    public static function components(bool $stirEditable = true): array
    {
        return [
            Section::make('Ustaxona ma\'lumotlari')
                ->description('Mijozlar va xaridorlar ustaxona nomi va shahrini ko\'radi.')
                ->icon('heroicon-o-building-storefront')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')
                            ->label('Nomi')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('Turbo Servis'),
                        TextInput::make('stir')
                            ->label('STIR')
                            ->helperText('9 ta raqam')
                            ->required($stirEditable)
                            ->disabled(! $stirEditable)
                            ->dehydrated($stirEditable)
                            ->length(9)
                            ->mask('999999999')
                            ->regex('/^\d{9}$/')
                            ->validationMessages(['regex' => "STIR 9 ta raqamdan iborat bo'lishi kerak."]),
                        TextInput::make('phone')
                            ->label('Telefon')
                            ->tel()
            // Filament tel() o'z qattiq regex'ini qo'yadi: "+998 (90) ...", Telegram NBSP, tab rad etilardi.
            // Tekshiruvni PhoneNormalizer qiladi (raqam bo'lmagan hamma belgini olib tashlaydi).
                            ->telRegex('/^[\s\S]*$/u')
                            ->required()
                            ->placeholder('+998 71 123 45 67'),
                        TextInput::make('city')
                            ->label('Shahar')
                            ->required()
                            ->maxLength(80)
                            ->placeholder('Toshkent'),
                        TextInput::make('address')
                            ->label('Manzil')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('lat')
                            ->label('Kenglik (ixtiyoriy)')
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90),
                        TextInput::make('lng')
                            ->label('Uzunlik (ixtiyoriy)')
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180),
                    ]),
                ]),
        ];
    }
}
