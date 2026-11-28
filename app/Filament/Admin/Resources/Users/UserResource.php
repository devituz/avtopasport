<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users;

use App\Enums\PlatformRole;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Support\AdminUi;
use App\Models\User;
use App\Support\AuditLogger;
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
use Illuminate\Support\Facades\DB;
use UnitEnum;

final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Tizim';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'foydalanuvchi';

    protected static ?string $pluralModelLabel = 'Foydalanuvchilar';

    protected static ?string $recordTitleAttribute = 'name';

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
            'Telefon' => (string) $record->phone,
            'Rol' => (string) AdminUi::label($record->platform_role),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount(['workshopMemberships', 'ownerships']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Foydalanuvchi')
                ->icon(Heroicon::OutlinedUser)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('name')->label('Ism'),
                        TextEntry::make('phone')->label('Telefon')->copyable()->fontFamily('mono'),
                        TextEntry::make('platform_role')
                            ->label('Platforma roli')
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('phone_verified_at')->label('Telefon tasdiqlangan')->dateTime('d.m.Y H:i')->placeholder('Tasdiqlanmagan'),
                        TextEntry::make('workshop_memberships_count')->label('Ustaxona a‘zoliklari'),
                        TextEntry::make('ownerships_count')->label('Egaliklar'),
                        TextEntry::make('public_id')->label('ID')->fontFamily('mono')->copyable(),
                        TextEntry::make('created_at')->label('Ro‘yxatdan o‘tgan')->dateTime('d.m.Y H:i'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Ism')->searchable()->sortable(),
                TextColumn::make('phone')->label('Telefon')->searchable()->copyable()->fontFamily('mono'),
                TextColumn::make('platform_role')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('workshop_memberships_count')->label('Ustaxonalar')->sortable()->toggleable(),
                TextColumn::make('ownerships_count')->label('Egaliklar')->sortable()->toggleable(),
                TextColumn::make('created_at')->label('Ro‘yxatdan o‘tgan')->dateTime('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('platform_role')->label('Rol')->options(PlatformRole::options()),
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
            ->emptyStateHeading('Foydalanuvchilar yo‘q')
            ->emptyStateDescription('Foydalanuvchilar ro‘yxatdan o‘tgach shu yerda ko‘rinadi.');
    }

    /**
     * Platforma rolini o'zgartirish — faqat super admin (UserPolicy::changeRole), o'zini emas.
     */
    public static function changeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->label('Rolni o‘zgartirish')
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->authorize('changeRole')
            ->modalHeading('Platforma rolini o‘zgartirish')
            ->modalDescription('Moderator admin panelga kiradi, super admin rollar va ustaxona holatini boshqaradi.')
            ->modalSubmitActionLabel('Saqlash')
            ->fillForm(fn (User $record): array => ['platform_role' => $record->platform_role->value])
            ->schema([
                Select::make('platform_role')
                    ->label('Yangi rol')
                    ->options(PlatformRole::options())
                    ->native(false)
                    ->required(),
            ])
            ->action(function (User $record, array $data): void {
                $new = PlatformRole::from((string) $data['platform_role']);

                AdminUi::run(static function () use ($record, $new): void {
                    $old = $record->platform_role;

                    if ($old === $new) {
                        return;
                    }

                    DB::transaction(static function () use ($record, $old, $new): void {
                        $record->forceFill(['platform_role' => $new])->save();

                        AuditLogger::log(
                            'user.role_changed',
                            $record,
                            ['platform_role' => $old->value],
                            ['platform_role' => $new->value],
                        );
                    });
                }, 'Rol yangilandi', "{$record->name}: {$new->label()}");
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
