<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vehicles;

use App\Enums\VehicleStatus;
use App\Filament\Admin\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Admin\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Admin\Resources\Vehicles\RelationManagers\VisitsRelationManager;
use App\Filament\Admin\Support\AdminUi;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\VehiclePhoto;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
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
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Mashinalar — faqat o'qish (+ tashriflar tarixi relation manager'i).
 */
final class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Reyestr';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'mashina';

    protected static ?string $pluralModelLabel = 'Mashinalar';

    protected static ?string $recordTitleAttribute = 'vin';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'plates' => fn ($q) => $q->whereNull('valid_to'),
                'currentOwnership.user',
            ])
            ->withCount('visits');
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['vin', 'plates.plate'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Vehicle $record */
        return "{$record->vin} — {$record->brand} {$record->model}";
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Vehicle $record */
        $plate = $record->plates->first();

        return [
            'Raqam' => $plate instanceof VehiclePlate ? (string) $plate->plate : '—',
            'Holat' => (string) AdminUi::label($record->status),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mashina')
                ->icon(Heroicon::OutlinedTruck)
                ->columnSpanFull()
                ->schema([
                    // Egasi yuklagan rasm (imzolangan URL). Bosilsa — to'liq o'lcham yangi oynada.
                    ImageEntry::make('photo_thumb')
                        ->label('Rasm')
                        ->visible(fn (Vehicle $record): bool => filled($record->photo_path))
                        ->state(fn (Vehicle $record): ?string => VehiclePhoto::urls($record)['thumb'] ?? null)
                        ->url(fn (Vehicle $record): ?string => VehiclePhoto::urls($record)['full'] ?? null)
                        ->openUrlInNewTab()
                        ->checkFileExistence(false)
                        ->imageHeight(160)
                        ->extraImgAttributes(fn (Vehicle $record): array => [
                            'alt' => "{$record->brand} {$record->model} {$record->year} rasmi",
                            'style' => 'border-radius: .75rem; object-fit: cover; aspect-ratio: 4 / 3;',
                        ]),
                    Grid::make(['default' => 1, 'md' => 4])->schema([
                        TextEntry::make('vin')->label('VIN')->fontFamily('mono')->copyable()->weight('bold')->columnSpan(['md' => 2]),
                        TextEntry::make('status')
                            ->label('Holat')
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('current_plate')
                            ->label('Davlat raqami')
                            ->state(fn (Vehicle $record): ?string => $record->currentPlate()?->plate)
                            ->fontFamily('mono')
                            ->placeholder('—'),
                        TextEntry::make('brand')->label('Marka'),
                        TextEntry::make('model')->label('Model'),
                        TextEntry::make('year')->label('Yil'),
                        TextEntry::make('color')->label('Rang')->placeholder('—'),
                        TextEntry::make('engine')->label('Dvigatel')->placeholder('—'),
                        TextEntry::make('owner')
                            ->label('Joriy egasi')
                            ->state(fn (Vehicle $record): ?string => ($o = $record->currentOwnership) !== null && $o->user !== null
                                ? "{$o->user->name} ({$o->user->phone})"
                                : null)
                            ->helperText(fn (Vehicle $record): ?string => AdminUi::label($record->currentOwnership?->status))
                            ->placeholder('Egasi yo‘q'),
                        TextEntry::make('owners_count')
                            ->label('Egalar soni')
                            ->state(fn (Vehicle $record): int => $record->ownersCount()),
                        TextEntry::make('visits_count')->label('Tashriflar'),
                    ]),
                ]),
            Section::make('Raqamlar tarixi va kelib chiqishi')
                ->icon(Heroicon::OutlinedClock)
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('plates_history')
                            ->label('Davlat raqamlari')
                            ->state(fn (Vehicle $record): array => $record->plates()
                                ->orderByDesc('valid_from')
                                ->get()
                                ->map(fn (VehiclePlate $p): string => sprintf(
                                    '%s · %s — %s',
                                    $p->plate,
                                    Carbon::make($p->valid_from)?->format('d.m.Y') ?? '?',
                                    Carbon::make($p->valid_to)?->format('d.m.Y') ?? 'hozir',
                                ))
                                ->all())
                            ->listWithLineBreaks()
                            ->fontFamily('mono')
                            ->placeholder('Raqam kiritilmagan'),
                        TextEntry::make('createdByWorkshop.name')->label('Kiritgan ustaxona')->placeholder('Egasi o‘zi qo‘shgan'),
                        TextEntry::make('created_at')->label('Ro‘yxatga olingan')->dateTime('d.m.Y H:i'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('vin')->label('VIN')->searchable()->fontFamily('mono')->copyable()
                    ->description(fn (Vehicle $record): string => "{$record->brand} {$record->model} · {$record->year}"),
                TextColumn::make('plates.plate')
                    ->label('Raqam')
                    ->fontFamily('mono')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('currentOwnership.user.name')->label('Egasi')->placeholder('—')->toggleable(),
                TextColumn::make('visits_count')->label('Tashriflar')->sortable()->alignCenter(),
                TextColumn::make('created_at')->label('Qo‘shilgan')->dateTime('d.m.Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Holat')->options(VehicleStatus::options()),
                SelectFilter::make('brand')
                    ->label('Marka')
                    ->options(fn (): array => Vehicle::query()->distinct()->orderBy('brand')->pluck('brand', 'brand')->all())
                    ->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedTruck)
            ->emptyStateHeading('Mashinalar yo‘q')
            ->emptyStateDescription('Egalar yoki ustaxonalar mashina qo‘shgach shu yerda ko‘rinadi.');
    }

    public static function getRelations(): array
    {
        return [
            VisitsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicles::route('/'),
            'view' => ViewVehicle::route('/{record}'),
        ];
    }
}
