<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Pages\Auth;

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
        return 'Ustaxona paneliga kirish';
    }

    public function getSubheading(): string
    {
        return 'Telefon raqamingiz va parolingizni kiriting';
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('Telefon raqami')
            ->tel()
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
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.phone' => "Telefon raqami yoki parol noto'g'ri, yoki sizda ustaxona paneliga ruxsat yo'q.",
        ]);
    }
}
