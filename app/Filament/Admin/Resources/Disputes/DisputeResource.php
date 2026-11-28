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
use UnitEnum;

/**
 * Nizolar — moderator hal qiladi (ResolveDispute).
 */
final class DisputeResource extends Resource
{
    protected static ?string $model = Dispute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Moderatsiya';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'nizo';

    protected static ?string $pluralModelLabel = 'Nizolar';

    protected static bool $isGloballySearchable = false;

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
        return 'Ochiq nizolar';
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
            Section::make('Nizo')
                ->icon(Heroicon::OutlinedScale)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('status')
                            ->label('Holat')
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('visit.public_id')
                            ->label('Tashrif')
                            ->fontFamily('mono')
                            ->helperText(fn (Dispute $record): string => self::visitSummary($record))
                            ->url(fn (Dispute $record): ?string => $record->visit !== null
                                ? ServiceVisitResource::getUrl('view', ['record' => $record->visit])
                                : null),
                        TextEntry::make('visit.workshop.name')->label('Ustaxona')->placeholder('—'),
                        TextEntry::make('opener.name')
                            ->label('Ochgan (ega)')
                            ->helperText(fn (Dispute $record): string => (string) $record->opener?->phone),
                        TextEntry::make('created_at')->label('Ochilgan')->dateTime('d.m.Y H:i'),
                        TextEntry::make('resolved_at')->label('Hal qilingan')->dateTime('d.m.Y H:i')->placeholder('—'),
                    ]),
                ]),
            Section::make('Tomonlar fikri')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('reason')->label('Egasining e‘tirozi')->prose(),
                    TextEntry::make('workshop_response')->label('Ustaxona javobi')->prose()->placeholder('Ustaxona hali javob bermagan'),
                    TextEntry::make('resolution_note')->label('Moderator qarori')->prose()->placeholder('—'),
                    TextEntry::make('resolver.name')->label('Hal qilgan moderator')->placeholder('—'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('visit.vehicle.vin')
                    ->label('Mashina')
                    ->fontFamily('mono')
                    ->searchable()
                    ->description(fn (Dispute $record): string => self::visitSummary($record)),
                TextColumn::make('visit.workshop.name')->label('Ustaxona')->toggleable(),
                TextColumn::make('reason')->label('E‘tiroz')->limit(60)->wrap()
                    ->tooltip(fn (Dispute $record): string => (string) $record->reason),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('created_at')->label('Ochilgan')->dateTime('d.m.Y')->sortable(),
                TextColumn::make('resolver.name')->label('Hal qilgan')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Holat')->options(DisputeStatus::options())->multiple(),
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
            ->emptyStateHeading('Nizolar yo‘q')
            ->emptyStateDescription('Ega tasdiqlangan yozuvga e‘tiroz bildirsa, shu yerda paydo bo‘ladi.');
    }

    public static function visitSummary(Dispute $record): string
    {
        $visit = $record->visit;

        if ($visit === null) {
            return '';
        }

        return trim(sprintf(
            '%s %s · %s · %s km',
            $visit->vehicle?->brand,
            $visit->vehicle?->model,
            $visit->visit_date?->format('d.m.Y') ?? '',
            number_format((int) $visit->odometer_km, 0, '.', ' '),
        ));
    }

    public static function resolveAction(): Action
    {
        return Action::make('resolve')
            ->label('Hal qilish')
            ->icon(Heroicon::OutlinedScale)
            ->color('primary')
            ->authorize('resolve')
            ->visible(fn (Dispute $record): bool => $record->isOpen())
            ->modalHeading('Nizoni hal qilish')
            ->modalDescription('Qaror yakuniy. Har ikki holatda tashrif yana "tasdiqlangan" bo‘ladi; e‘tiroz asosli deb topilsa, bu ishonch baliga ta‘sir qiladi va ustaxona tuzatish kiritishi mumkin.')
            ->modalSubmitActionLabel('Qarorni saqlash')
            ->schema([
                ToggleButtons::make('result')
                    ->label('Qaror')
                    ->options([
                        DisputeStatus::Upheld->value => 'E‘tiroz asosli',
                        DisputeStatus::Rejected->value => 'E‘tiroz rad etildi',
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
                    ->label('Izoh (asoslash)')
                    ->helperText('Ega va ustaxona ko‘radi.')
                    ->required()
                    ->minLength(5)
                    ->maxLength(2000)
                    ->rows(4),
            ])
            ->action(function (Dispute $record, array $data): void {
                $result = DisputeStatus::from((string) $data['result']);

                AdminUi::run(
                    static fn () => app(ResolveDispute::class)->handle(AdminUi::actor(), $record, $result, (string) $data['note']),
                    'Nizo hal qilindi',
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
