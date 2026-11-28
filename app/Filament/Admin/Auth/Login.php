<?php

declare(strict_types=1);

namespace App\Filament\Admin\Auth;

use App\Support\PhoneNormalizer;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Admin panelga kirish: email o'rniga telefon raqami (+998XXXXXXXXX).
 */
final class Login extends BaseLogin
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getPhoneFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getRememberFormComponent(),
            ]);
    }

    public function getHeading(): string
    {
        return 'AvtoPasport boshqaruvi';
    }

    public function getSubheading(): string
    {
        return 'Moderatorlar uchun kirish';
    }

    protected function getPhoneFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('Telefon raqami')
            ->tel()
            ->placeholder('+998 90 123 45 67')
            ->prefixIcon('heroicon-o-phone')
            ->required()
            ->autocomplete('tel')
            ->autofocus()
            ->extraInputAttributes(['inputmode' => 'tel']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        try {
            $phone = PhoneNormalizer::normalize((string) ($data['phone'] ?? ''));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'data.phone' => "Telefon raqami noto'g'ri. Format: +998XXXXXXXXX",
            ]);
        }

        return [
            'phone' => $phone,
            'password' => $data['password'] ?? '',
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.phone' => "Telefon raqami yoki parol noto'g'ri.",
        ]);
    }
}
