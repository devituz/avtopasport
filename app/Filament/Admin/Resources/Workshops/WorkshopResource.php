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
use App\Support\PhoneNormalizer;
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

final class WorkshopResource extends Resource
{
    protected static ?string $model = Workshop::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return __('Moderatsiya');
    }

    public static function getModelLabel(): string
    {
        return __('ustaxona');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ustaxonalar');
    }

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
            __('STIR') => (string) $record->stir,
            __('Holat') => (string) AdminUi::label($record->status),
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
        return __('Tasdiq kutayotgan ustaxonalar');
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
            Section::make(__('Ustaxona'))
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('name')->label(__('Nomi'))->weight('bold'),
                        TextEntry::make('status')
                            ->label(__('Holat'))
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('stir')->label(__('STIR'))->fontFamily('mono')->copyable(),
                        TextEntry::make('city')->label(__('Shahar')),
                        TextEntry::make('address')->label(__('Manzil'))->columnSpan(['md' => 2]),
                        TextEntry::make('phone')->label(__('Telefon'))->formatStateUsing(fn (?string $state): string => PhoneNormalizer::display($state))->copyable()->copyableState(fn (?string $state): string => (string) $state)->fontFamily('mono'),
                        TextEntry::make('slug')->label(__('Panel manzili'))->fontFamily('mono'),
                        TextEntry::make('admins')
                            ->label(__('Adminlar'))
                            ->state(fn (Workshop $record): array => $record->members()
                                ->with('user:id,name,phone')
                                ->where('active', true)
                                ->where('role', WorkshopRole::Admin->value)
                                ->get()
                                ->map(fn ($m): string => $m->user !== null
                                    ? $m->user->name.' ('.PhoneNormalizer::display($m->user->phone).')'
                                    : __(':phone (taklif)', ['phone' => PhoneNormalizer::display($m->invited_phone)]))
                                ->all())
                            ->listWithLineBreaks()
                            ->placeholder(__('Admin yo‘q')),
                    ]),
                ]),
            Section::make(__('Statistika'))
                ->icon(Heroicon::OutlinedChartBar)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 2, 'md' => 4])->schema([
                        TextEntry::make('members_count')->label(__('Aktiv a‘zolar')),
                        TextEntry::make('visits_count')->label(__('Tashriflar')),
                        TextEntry::make('verified_at')->label(__('Tasdiqlangan sana'))->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('created_at')->label(__('Ro‘yxatdan o‘tgan'))->dateTime('d.m.Y H:i'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Nomi'))->searchable()->sortable()->weight('medium')
                    ->description(fn (Workshop $record): string => (string) $record->city),
                TextColumn::make('stir')->label(__('STIR'))->searchable()->fontFamily('mono')->toggleable(),
                TextColumn::make('phone')->label(__('Telefon'))->formatStateUsing(fn (?string $state): string => PhoneNormalizer::display($state))->fontFamily('mono')->toggleable(),
                TextColumn::make('status')
                    ->label(__('Holat'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('members_count')->label(__('A‘zolar'))->sortable()->toggleable(),
                TextColumn::make('visits_count')->label(__('Tashriflar'))->sortable()->toggleable(),
                TextColumn::make('created_at')->label(__('Yaratilgan'))->dateTime('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Holat'))->options(WorkshopStatus::options()),
                SelectFilter::make('city')
                    ->label(__('Shahar'))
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
            ->emptyStateHeading(__('Ustaxonalar yo‘q'))
            ->emptyStateDescription(__('Ustaxonalar /workshop panelida ro‘yxatdan o‘tadi.'));
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label(__('Tasdiqlash'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('setStatus')
            ->visible(fn (Workshop $record): bool => $record->status === WorkshopStatus::Pending)
            ->requiresConfirmation()
            ->modalHeading(__('Ustaxonani tasdiqlash'))
            ->modalDescription(__('Tasdiqlangan ustaxona yozuvlari yuqori ishonch oladi va egasiz mashinalar tarixini ko‘ra oladi.'))
            ->modalSubmitActionLabel(__('Tasdiqlash'))
            ->action(function (Workshop $record): void {
                AdminUi::run(
                    static fn () => app(SetWorkshopStatus::class)->handle(AdminUi::actor(), $record, WorkshopStatus::Verified),
                    __('Ustaxona tasdiqlandi'),
                    $record->name,
                );
            });
    }

    public static function setStatusAction(): Action
    {
        return Action::make('setStatus')
            ->label(__('Holatni o‘zgartirish'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('warning')
            ->authorize('setStatus')
            ->modalHeading(__('Ustaxona holatini o‘zgartirish'))
            ->modalDescription(__('To‘xtatilgan yoki bloklangan ustaxona yangi tashrif yarata olmaydi. Bloklangan ustaxona yozuvlari past ishonch oladi.'))
            ->modalSubmitActionLabel(__('Saqlash'))
            ->schema([
                Select::make('status')
                    ->label(__('Yangi holat'))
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
                    __('Holat yangilandi'),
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
