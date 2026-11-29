<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Disputes;

use App\Actions\Disputes\ResolveDispute;
use App\Enums\DisputeStatus;
use App\Filament\Admin\Resources\Disputes\Pages\ListDisputes;
use App\Filament\Admin\Resources\Disputes\Pages\ViewDispute;
use App\Filament\Admin\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Admin\Support\AdminUi;
use App\Models\Dispute;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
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

/**
 * Nizolar — moderator hal qiladi (ResolveDispute).
 */
final class DisputeResource extends Resource
{
    protected static ?string $model = Dispute::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 30;

    protected static bool $isGloballySearchable = false;

    public static function getNavigationGroup(): string
    {
        return __('Moderatsiya');
    }

    public static function getModelLabel(): string
    {
        return __('nizo');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Nizolar');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Dispute>
     */
    public static function openQuery(): Builder
    {
        return Dispute::query()->whereIn('status', [
            DisputeStatus::Open->value,
            DisputeStatus::WorkshopResponded->value,
        ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::openQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return __('Ochiq nizolar');
    }

    /**
     * @return list<string>
     */
    public static function eagerRelations(): array
    {
        return ['visit.vehicle', 'visit.workshop', 'opener', 'resolver'];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(self::eagerRelations());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Nizo'))
                ->icon(Heroicon::OutlinedScale)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('status')
                            ->label(__('Holat'))
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('visit.public_id')
                            ->label(__('Tashrif'))
                            ->fontFamily('mono')
                            ->helperText(fn (Dispute $record): string => self::visitSummary($record))
                            ->url(fn (Dispute $record): ?string => $record->visit !== null
                                ? ServiceVisitResource::getUrl('view', ['record' => $record->visit])
                                : null),
                        TextEntry::make('visit.workshop.name')->label(__('Ustaxona'))->placeholder('—'),
                        TextEntry::make('opener.name')
                            ->label(__('Ochgan (ega)'))
                            ->helperText(fn (Dispute $record): string => PhoneNormalizer::display($record->opener?->phone)),
                        TextEntry::make('created_at')->label(__('Ochilgan'))->dateTime('d.m.Y H:i'),
                        TextEntry::make('resolved_at')->label(__('Hal qilingan'))->dateTime('d.m.Y H:i')->placeholder('—'),
                    ]),
                ]),
            Section::make(__('Tomonlar fikri'))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('reason')->label(__('Egasining e‘tirozi'))->prose(),
                    TextEntry::make('workshop_response')->label(__('Ustaxona javobi'))->prose()->placeholder(__('Ustaxona hali javob bermagan')),
                    TextEntry::make('resolution_note')->label(__('Moderator qarori'))->prose()->placeholder('—'),
                    TextEntry::make('resolver.name')->label(__('Hal qilgan moderator'))->placeholder('—'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('visit.vehicle.vin')
                    ->label(__('Mashina'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->description(fn (Dispute $record): string => self::visitSummary($record)),
                TextColumn::make('visit.workshop.name')->label(__('Ustaxona'))->toggleable(),
                TextColumn::make('reason')->label(__('E‘tiroz'))->wrap()->lineClamp(3)
                    ->tooltip(fn (Dispute $record): string => (string) $record->reason),
                TextColumn::make('status')
                    ->label(__('Holat'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('created_at')->label(__('Ochilgan'))->dateTime('d.m.Y')->sortable(),
                TextColumn::make('resolver.name')->label(__('Hal qilgan'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Holat'))->options(DisputeStatus::options())->multiple(),
            ])
            ->recordActions([
                ViewAction::make(),
                self::resolveAction(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedScale)
            ->emptyStateHeading(__('Nizolar yo‘q'))
            ->emptyStateDescription(__('Ega tasdiqlangan yozuvga e‘tiroz bildirsa, shu yerda paydo bo‘ladi.'));
    }

    public static function visitSummary(Dispute $record): string
    {
        $visit = $record->visit;

        if ($visit === null) {
            return '';
        }

        return trim(sprintf(
            '%s %s · %s · %s '.__('km'),
            $visit->vehicle?->brand,
            $visit->vehicle?->model,
            $visit->visit_date?->format('d.m.Y') ?? '',
            number_format((int) $visit->odometer_km, 0, '.', ' '),
        ));
    }

    public static function resolveAction(): Action
    {
        return Action::make('resolve')
            ->label(__('Hal qilish'))
            ->icon(Heroicon::OutlinedScale)
            ->color('primary')
            ->authorize('resolve')
            ->visible(fn (Dispute $record): bool => $record->isOpen())
            ->modalHeading(__('Nizoni hal qilish'))
            ->modalDescription(__('Qaror yakuniy. Har ikki holatda tashrif yana "tasdiqlangan" bo‘ladi; e‘tiroz asosli deb topilsa, bu ishonch baliga ta‘sir qiladi va ustaxona tuzatish kiritishi mumkin.'))
            ->modalSubmitActionLabel(__('Qarorni saqlash'))
            ->schema([
                ToggleButtons::make('result')
                    ->label(__('Qaror'))
                    ->options([
                        DisputeStatus::Upheld->value => __('E‘tiroz asosli'),
                        DisputeStatus::Rejected->value => __('E‘tiroz rad etildi'),
                    ])
                    ->colors([
                        DisputeStatus::Upheld->value => 'warning',
                        DisputeStatus::Rejected->value => 'success',
                    ])
                    ->icons([
                        DisputeStatus::Upheld->value => Heroicon::OutlinedExclamationTriangle,
                        DisputeStatus::Rejected->value => Heroicon::OutlinedCheckCircle,
                    ])
                    ->inline()
                    ->required(),
                Textarea::make('note')
                    ->label(__('Izoh (asoslash)'))
                    ->helperText(__('Ega va ustaxona ko‘radi.'))
                    ->required()
                    ->minLength(5)
                    ->maxLength(2000)
                    ->rows(4),
            ])
            ->action(function (Dispute $record, array $data): void {
                $result = DisputeStatus::from((string) $data['result']);

                AdminUi::run(
                    static fn () => app(ResolveDispute::class)->handle(AdminUi::actor(), $record, $result, (string) $data['note']),
                    __('Nizo hal qilindi'),
                    $result->label(),
                );
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDisputes::route('/'),
            'view' => ViewDispute::route('/{record}'),
        ];
    }
}
