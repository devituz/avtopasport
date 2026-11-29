<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Pages\Auth;

use App\Support\PasteTolerantPassword;
use App\Support\PhoneNormalizer;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Ustaxona paneliga telefon raqami + parol bilan kirish.
 */
final class Login extends BaseLogin
{
    public function getHeading(): string
    {
        return __('Ustaxona paneliga kirish');
    }

    public function getSubheading(): string
    {
        return __('Telefon raqamingiz va parolingizni kiriting');
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label(__('Telefon raqami'))
            ->tel()
            // Filament tel() o'z qattiq regex'ini qo'yadi: "+998 (90) ...", Telegram NBSP, tab rad etilardi.
            // Tekshiruvni PhoneNormalizer qiladi (raqam bo'lmagan hamma belgini olib tashlaydi).
            ->telRegex('/^[\s\S]*$/u')
            ->placeholder('+998 90 123 45 67')
            ->prefixIcon('heroicon-o-phone')
            ->required()
            ->autocomplete('tel')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        try {
            $phone = PhoneNormalizer::normalize((string) ($data['phone'] ?? ''));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.phone' => $e->getMessage()]);
        }

        return [
            'phone' => $phone,
            // Nusxalangan parol chetidagi probel/yangi qatorga chidamli (avval aynan o'zi tekshiriladi).
            'password' => PasteTolerantPassword::resolve($phone, (string) $data['password']),
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.phone' => __("Telefon raqami yoki parol noto'g'ri, yoki sizda ustaxona paneliga ruxsat yo'q."),
        ]);
    }

    /**
     * Filament standarti limitni faqat IP bo'yicha qo'yadi (5/daq). Hakaton zali yoki ofis bitta Wi-Fi (bitta IP)
     * orqasida bo'lsa, begona odamlar bir-birini bloklaydi. Kalit: telefon + IP — bitta raqamga parol terib
     * ko'rish (brute force) baribir 5/daq bilan cheklanadi.
     */
    protected function getRateLimitKey($method, $component = null): string
    {
        $method ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, limit: 2)[1]['function'];
        $component ??= self::class;
        $phone = preg_replace('/\D+/', '', (string) data_get($this->data, 'phone', '')) ?? '';

        return 'livewire-rate-limiter:'.sha1($component.'|'.$method.'|'.$phone.'|'.request()->ip());
    }
}
