<?php

declare(strict_types=1);

namespace App\Providers;

use Filament\Forms\Components\DateTimePicker;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;

/**
 * Filament panellari va domen (Enum, Action, Notification) matnlarining ruscha tarjimasi: `lang/panels/{locale}.json`.
 * Kalit — o'zbekcha matnning o'zi (uz uchun tarjima shart emas). Bir xil kalit `lang/ru.json` da ham bo'lsa,
 * asosiy fayl ustun (Laravel JSON yo'llarini avval, `lang/` ni oxirida birlashtiradi).
 */
final class TranslationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving('translator', static function (Translator $translator): void {
            $translator->addJsonPath(lang_path('panels'));
        });

        // JS taqvim joriy interfeys tilida (AppServiceProvider `uz` ni qat'iy qo'yadi — bu chaqiruv undan keyin ishlaydi).
        DateTimePicker::configureUsing(static function (DateTimePicker $component): void {
            $component->locale(static fn (): string => app()->getLocale() === 'ru' ? 'ru' : 'uz');
        });
    }
}
