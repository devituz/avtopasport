<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Workshops;

use App\Actions\Workshops\SetWorkshopStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Filament\Admin\Resources\Workshops\Pages\ListWorkshops;
use App\Filament\Admin\Resources\Workshops\Pages\ViewWorkshop;
use App\Filament\Admin\Support\AdminUi;
use App\Models\Workshop;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use UnitEnum;

final class WorkshopResource extends Resource
{
    protected static ?string $model = Workshop::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Moderatsiya';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'ustaxona';

    protected static ?string $pluralModelLabel = 'Ustaxonalar';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'stir', 'city'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Workshop $record */
        return [
            'STIR' => (string) $record->stir,
            'Holat' => (string) AdminUi::label($record->status),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Workshop::query()->where('status', WorkshopStatus::Pending->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Tasdiq kutayotgan ustaxonalar';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount([
                'members' => fn (Builder $q) => $q->where('active', true),
                'visits',
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ustaxona')
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('name')->label('Nomi')->weight('bold'),
                        TextEntry::make('status')
                            ->label('Holat')
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('stir')->label('STIR')->fontFamily('mono')->copyable(),
                        TextEntry::make('city')->label('Shahar'),
                        TextEntry::make('address')->label('Manzil')->columnSpan(['md' => 2]),
                        TextEntry::make('phone')->label('Telefon')->copyable()->fontFamily('mono'),
                        TextEntry::make('slug')->label('Panel manzili')->fontFamily('mono'),
                        TextEntry::make('admins')
                            ->label('Adminlar')
                            ->state(fn (Workshop $record): array => $record->members()
                                ->with('user:id,name,phone')
                                ->where('active', true)
                                ->where('role', WorkshopRole::Admin->value)
                                ->get()
                                ->map(fn ($m): string => $m->user !== null
                                    ? "{$m->user->name} ({$m->user->phone})"
                                    : (string) $m->invited_phone.' (taklif)')
                                ->all())
                            ->listWithLineBreaks()
                            ->placeholder('Admin yo‘q'),
                    ]),
                ]),
            Section::make('Statistika')
                ->icon(Heroicon::OutlinedChartBar)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 2, 'md' => 4])->schema([
                        TextEntry::make('members_count')->label('Aktiv a‘zolar'),
                        TextEntry::make('visits_count')->label('Tashriflar'),
                        TextEntry::make('verified_at')->label('Tasdiqlangan sana')->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('created_at')->label('Ro‘yxatdan o‘tgan')->dateTime('d.m.Y H:i'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nomi')->searchable()->sortable()->weight('medium')
                    ->description(fn (Workshop $record): string => (string) $record->city),
                TextColumn::make('stir')->label('STIR')->searchable()->fontFamily('mono')->toggleable(),
                TextColumn::make('phone')->label('Telefon')->fontFamily('mono')->toggleable(),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('members_count')->label('A‘zolar')->sortable()->toggleable(),
                TextColumn::make('visits_count')->label('Tashriflar')->sortable()->toggleable(),
                TextColumn::make('created_at')->label('Yaratilgan')->dateTime('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Holat')->options(WorkshopStatus::options()),
                SelectFilter::make('city')
                    ->label('Shahar')
                    ->options(fn (): array => Workshop::query()->distinct()->orderBy('city')->pluck('city', 'city')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    self::verifyAction(),
                    self::setStatusAction(),
                ]),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedWrenchScrewdriver)
            ->emptyStateHeading('Ustaxonalar yo‘q')
            ->emptyStateDescription('Ustaxonalar /workshop panelida ro‘yxatdan o‘tadi.');
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Tasdiqlash')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('setStatus')
            ->visible(fn (Workshop $record): bool => $record->status === WorkshopStatus::Pending)
            ->requiresConfirmation()
            ->modalHeading('Ustaxonani tasdiqlash')
            ->modalDescription('Tasdiqlangan ustaxona yozuvlari yuqori ishonch oladi va egasiz mashinalar tarixini ko‘ra oladi.')
            ->modalSubmitActionLabel('Tasdiqlash')
            ->action(function (Workshop $record): void {
                AdminUi::run(
                    static fn () => app(SetWorkshopStatus::class)->handle(AdminUi::actor(), $record, WorkshopStatus::Verified),
                    'Ustaxona tasdiqlandi',
                    $record->name,
                );
            });
    }

    public static function setStatusAction(): Action
    {
        return Action::make('setStatus')
            ->label('Holatni o‘zgartirish')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('warning')
            ->authorize('setStatus')
            ->modalHeading('Ustaxona holatini o‘zgartirish')
            ->modalDescription('To‘xtatilgan yoki bloklangan ustaxona yangi tashrif yarata olmaydi. Bloklangan ustaxona yozuvlari past ishonch oladi.')
            ->modalSubmitActionLabel('Saqlash')
            ->schema([
                Select::make('status')
                    ->label('Yangi holat')
                    ->options(fn (Workshop $record): array => array_diff_key(
                        WorkshopStatus::options(),
                        [$record->status->value => true],
                    ))
                    ->native(false)
                    ->required(),
            ])
            ->action(function (Workshop $record, array $data): void {
                $status = WorkshopStatus::from((string) $data['status']);

                AdminUi::run(
                    static fn () => app(SetWorkshopStatus::class)->handle(AdminUi::actor(), $record, $status),
                    'Holat yangilandi',
                    "{$record->name}: {$status->label()}",
                );
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkshops::route('/'),
            'view' => ViewWorkshop::route('/{record}'),
        ];
    }
}
