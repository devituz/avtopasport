<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users;

use App\Actions\Users\ChangePlatformRole;
use App\Enums\PlatformRole;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Support\AdminUi;
use App\Models\User;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return __('Tizim');
    }

    public static function getModelLabel(): string
    {
        return __('foydalanuvchi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Foydalanuvchilar');
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'phone'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [
            __('Telefon') => PhoneNormalizer::display($record->phone),
            __('Rol') => (string) AdminUi::label($record->platform_role),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount(['workshopMemberships', 'ownerships']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Foydalanuvchi'))
                ->icon(Heroicon::OutlinedUser)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('name')->label(__('Ism')),
                        TextEntry::make('phone')->label(__('Telefon'))->formatStateUsing(fn (?string $state): string => PhoneNormalizer::display($state))->copyable()->copyableState(fn (?string $state): string => (string) $state)->fontFamily('mono'),
                        TextEntry::make('platform_role')
                            ->label(__('Platforma roli'))
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('phone_verified_at')->label(__('Telefon tasdiqlangan'))->dateTime('d.m.Y H:i')->placeholder(__('Tasdiqlanmagan')),
                        TextEntry::make('workshop_memberships_count')->label(__('Ustaxona a‘zoliklari')),
                        TextEntry::make('ownerships_count')->label(__('Egaliklar')),
                        TextEntry::make('public_id')->label(__('ID'))->fontFamily('mono')->copyable(),
                        TextEntry::make('created_at')->label(__('Ro‘yxatdan o‘tgan'))->dateTime('d.m.Y H:i'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Ism'))->searchable()->sortable(),
                TextColumn::make('phone')->label(__('Telefon'))->formatStateUsing(fn (?string $state): string => PhoneNormalizer::display($state))
                    // "90 123", "+998 (90) 123" ham topilsin: qidiruvdagi raqamlar bo'yicha (bazada +998XXXXXXXXX).
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('phone', 'like', '%'.(preg_replace('/\D+/', '', $search) ?: $search).'%'))
                    ->copyable()->copyableState(fn (?string $state): string => (string) $state)->fontFamily('mono'),
                TextColumn::make('platform_role')
                    ->label(__('Rol'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('workshop_memberships_count')->label(__('Ustaxonalar'))->sortable()->toggleable(),
                TextColumn::make('ownerships_count')->label(__('Egaliklar'))->sortable()->toggleable(),
                TextColumn::make('created_at')->label(__('Ro‘yxatdan o‘tgan'))->dateTime('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('platform_role')->label(__('Rol'))->options(PlatformRole::options()),
            ])
            ->recordActions([
                ViewAction::make(),
                self::changeRoleAction(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedUsers)
            ->emptyStateHeading(__('Foydalanuvchilar yo‘q'))
            ->emptyStateDescription(__('Foydalanuvchilar ro‘yxatdan o‘tgach shu yerda ko‘rinadi.'));
    }

    /**
     * Platforma rolini o'zgartirish — faqat super admin (UserPolicy::changeRole), o'zini emas.
     */
    public static function changeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->label(__('Rolni o‘zgartirish'))
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->authorize('changeRole')
            ->modalHeading(__('Platforma rolini o‘zgartirish'))
            ->modalDescription(__('Moderator admin panelga kiradi, super admin rollar va ustaxona holatini boshqaradi.'))
            ->modalSubmitActionLabel(__('Saqlash'))
            ->fillForm(fn (User $record): array => ['platform_role' => $record->platform_role->value])
            ->schema([
                Select::make('platform_role')
                    ->label(__('Yangi rol'))
                    ->options(PlatformRole::options())
                    ->native(false)
                    ->required(),
            ])
            ->action(function (User $record, array $data): void {
                $new = PlatformRole::from((string) $data['platform_role']);

                AdminUi::run(static function () use ($record, $new): void {
                    app(ChangePlatformRole::class)->handle(AdminUi::actor(), $record, $new);
                }, __('Rol yangilandi'), "{$record->name}: {$new->label()}");
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}
