<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Vehicles;

use App\Enums\VehicleStatus;
use App\Enums\VisitStatus;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Workshop\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Workshop\Support\AllowedVehicles;
use App\Filament\Workshop\Support\Fmt;
use App\Filament\Workshop\Support\VehicleHistory;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Support\VehiclePhoto;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Faqat o'qish: ustaxonaga ruxsat etilgan mashinalar (AllowedVehicles). Tarix — joriy tenant uchun VehiclePolicy::viewHistoryIn bilan.
 */
final class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    public static function getNavigationGroup(): string
    {
        return __('Ish');
    }

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('mashina');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Mashinalar');
    }

    protected static ?string $recordTitleAttribute = 'vin';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<Vehicle>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Workshop|null $workshop */
        $workshop = Filament::getTenant();

        if ($workshop === null) {
            return Vehicle::query()->whereRaw('1 = 0');
        }

        return AllowedVehicles::query($workshop)
            ->with(['plates' => static fn ($q) => $q->whereNull('valid_to')])
            ->withCount(['visits as workshop_visits_count' => static fn ($q) => $q->where('workshop_id', $workshop->getKey())])
            // Ro'yxatda faqat shu ustaxonadagi probeg: boshqa ustaxonalar tarixi grant'siz sizib chiqmasin.
            ->withMax(['visits as last_km' => static fn ($q) => $q
                ->where('workshop_id', $workshop->getKey())
                ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])], 'odometer_km');
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        // ARCHITECTURE §14.3: VIN va davlat raqami (joriy + eski) bo'yicha; so'rov AllowedVehicles bilan cheklangan.
        return ['vin', 'brand', 'model', 'plates.plate'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Vehicle $record */
        return $record->brand.' '.$record->model.' · '.$record->vin;
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Vehicle $record */
        $plate = self::plateOf($record);

        return $plate !== null ? [__('Raqam') => $plate] : [];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Pasport'))
                ->icon('heroicon-o-identification')
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->columnSpanFull()
                ->schema([
                    // Mashina rasmi — faqat tarixga ruxsati bor ustaxonaga (grant / egasiz + verified), imzolangan URL.
                    ImageEntry::make('photo_thumb')
                        ->label(__('Rasm'))
                        ->visible(static fn (Vehicle $record): bool => filled($record->photo_path) && VehicleHistory::allowed($record))
                        ->state(static fn (Vehicle $record): ?string => VehiclePhoto::urls($record)['thumb'] ?? null)
                        ->url(static fn (Vehicle $record): ?string => VehiclePhoto::urls($record)['full'] ?? null)
                        ->openUrlInNewTab()
                        ->checkFileExistence(false)
                        ->imageHeight(160)
                        ->extraImgAttributes(static fn (Vehicle $record): array => [
                            'alt' => __(':vehicle rasmi', ['vehicle' => $record->brand.' '.$record->model.' '.$record->year]),
                            'style' => 'border-radius: .75rem; object-fit: cover; aspect-ratio: 4 / 3;',
                        ])
                        ->columnSpanFull(),
                    TextEntry::make('brand')
                        ->label(__('Marka / model'))
                        ->formatStateUsing(static fn (Vehicle $record): string => $record->brand.' '.$record->model),
                    TextEntry::make('year')->label(__('Yil')),
                    TextEntry::make('color')->label(__('Rang')),
                    TextEntry::make('status')
                        ->label(__('Holat'))
                        ->badge()
                        ->formatStateUsing(static fn (VehicleStatus $state): string => $state->label())
                        ->color(static fn (VehicleStatus $state): string => $state->color()),
                    TextEntry::make('vin')
                        ->label(__('VIN'))
                        ->fontFamily(FontFamily::Mono)
                        ->copyable()
                        ->copyMessage(__('Nusxalandi'))
                        ->columnSpan(['sm' => 2]),
                    TextEntry::make('plate')
                        ->label(__('Davlat raqami'))
                        ->state(static fn (Vehicle $record): ?string => self::plateOf($record))
                        ->fontFamily(FontFamily::Mono)
                        ->placeholder('—'),
                    TextEntry::make('last_km_entry')
                        ->label(__('Oxirgi tasdiqlangan probeg'))
                        ->state(static fn (Vehicle $record): ?int => VehicleHistory::allowed($record)
                            ? VehicleHistory::lastConfirmedKm($record)
                            : VehicleHistory::lastConfirmedKm($record, self::tenant()))
                        ->helperText(static fn (Vehicle $record): ?string => VehicleHistory::allowed($record) ? null : __('Faqat sizning ustaxonangizdagi yozuvlar bo\'yicha'))
                        ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                        ->suffix(__(' km'))
                        ->placeholder('—'),
                ]),
            Section::make(__('Xizmat tarixi'))
                ->icon('heroicon-o-clock')
                ->columnSpanFull()
                ->visible(static fn (Vehicle $record): bool => VehicleHistory::allowed($record))
                ->schema([
                    RepeatableEntry::make('history')
                        ->label(__('Xizmat tarixi'))
                        ->hiddenLabel()
                        ->state(static fn (Vehicle $record): array => VehicleHistory::visits($record, self::tenant())->all())
                        ->placeholder(__("Tasdiqlangan tashriflar yo'q"))
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 5])
                        ->schema(self::historyEntrySchema()),
                ]),
            Section::make(__('Tarix yopiq'))
                ->icon('heroicon-o-lock-closed')
                ->columnSpanFull()
                ->visible(static fn (Vehicle $record): bool => ! VehicleHistory::allowed($record))
                ->description(__("Boshqa ustaxonalardagi tarixni ko'rish uchun egasidan 6 xonali ruxsat kodini oling va \"Ruxsat kodi\" sahifasida kiriting. Kod 24 soatlik ruxsat beradi."))
                ->schema([]),
            // FR-6.3: o'z ustaxonasi yaratgan tashriflar grant'siz ham ko'rinadi (faqat shu ustaxonaniki).
            Section::make(__('Bizning yozuvlar'))
                ->icon('heroicon-o-building-storefront')
                ->description(__('Faqat shu ustaxonada kiritilgan tashriflar'))
                ->columnSpanFull()
                ->visible(static fn (Vehicle $record): bool => ! VehicleHistory::allowed($record)
                    && self::tenant() !== null
                    && VehicleHistory::ownVisits($record, self::tenant(), 1)->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('own_history')
                        ->label(__('Bizning yozuvlar'))
                        ->hiddenLabel()
                        ->state(static fn (Vehicle $record): array => self::tenant() !== null
                            ? VehicleHistory::ownVisits($record, self::tenant())->all()
                            : [])
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 5])
                        ->schema(self::historyEntrySchema()),
                ]),
        ]);
    }

    /**
     * @return list<TextEntry>
     */
    public static function historyEntrySchema(): array
    {
        return [
            TextEntry::make('visit_date')
                ->label(__('Sana'))
                ->date('d.m.Y')
                // O'z ustaxonasining yozuvi — tashrif sahifasiga havola (boshqa ustaxonaniki ochilmaydi).
                ->url(static fn (ServiceVisit $record): ?string => (int) $record->workshop_id === (int) self::tenant()?->getKey()
                    ? ServiceVisitResource::getUrl('view', ['record' => $record])
                    : null)
                ->color(static fn (ServiceVisit $record): ?string => (int) $record->workshop_id === (int) self::tenant()?->getKey() ? 'primary' : null),
            TextEntry::make('workshop.name')
                ->label(__('Ustaxona'))
                ->formatStateUsing(static fn (ServiceVisit $record): string => $record->workshop->name.', '.$record->workshop->city)
                ->icon(static fn (ServiceVisit $record): ?string => $record->workshop->isVerified() ? 'heroicon-s-check-badge' : null)
                ->iconColor('success'),
            TextEntry::make('odometer_km')
                ->label(__('Probeg'))
                ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                ->suffix(__(' km'))
                ->color(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null)
                ->icon(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'heroicon-o-exclamation-triangle' : null),
            TextEntry::make('status')
                ->label(__('Holat'))
                ->badge()
                ->formatStateUsing(static fn (VisitStatus $state): string => $state->label())
                ->color(static fn (VisitStatus $state): string => $state->color()),
            TextEntry::make('trust')
                ->label(__('Ishonch'))
                ->state(static fn (ServiceVisit $record): ?string => $record->status === VisitStatus::Draft ? null : ServiceVisitResource::trustOf($record)->score.' · '.ServiceVisitResource::trustOf($record)->level->label())
                ->badge()
                ->color(static fn (ServiceVisit $record): string => $record->status === VisitStatus::Draft ? 'gray' : ServiceVisitResource::trustOf($record)->level->color())
                ->placeholder('—'),
            TextEntry::make('works')
                ->label(__('Ishlar'))
                ->state(static fn (ServiceVisit $record): array => $record->items
                    ->map(static fn (ServiceItem $i): string => $i->category->label().': '.$i->description)
                    ->all())
                ->listWithLineBreaks()
                ->bulleted()
                ->limitList(5)
                ->expandableLimitedList()
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->striped()
            ->searchPlaceholder(__('VIN yoki davlat raqami'))
            ->columns([
                TextColumn::make('brand')
                    ->label(__('Mashina'))
                    ->formatStateUsing(static fn (Vehicle $record): string => $record->brand.' '.$record->model)
                    ->description(static fn (Vehicle $record): string => $record->year.' · '.$record->color),
                TextColumn::make('vin')
                    ->label(__('VIN'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable(query: static function (Builder $query, string $search): void {
                        $term = strtoupper(preg_replace('/\s+/', '', $search) ?? '');
                        $query->where(static fn (Builder $q) => $q
                            ->where('vin', 'like', '%'.$term.'%')
                            ->orWhereHas('plates', static fn (Builder $p) => $p->where('plate', 'like', '%'.$term.'%')));
                    }),
                TextColumn::make('plate')
                    ->label(__('Raqam'))
                    ->state(static fn (Vehicle $record): ?string => self::plateOf($record))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('Holat'))
                    ->badge()
                    ->formatStateUsing(static fn (VehicleStatus $state): string => $state->label())
                    ->color(static fn (VehicleStatus $state): string => $state->color()),
                TextColumn::make('workshop_visits_count')
                    ->label(__('Bizdagi tashriflar'))
                    ->alignEnd(),
                TextColumn::make('last_km')
                    ->label(__('Bizdagi oxirgi probeg'))
                    ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                    ->suffix(__(' km'))
                    ->placeholder('—')
                    ->alignEnd()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Holat'))
                    ->options(VehicleStatus::options()),
            ])
            ->recordActions([
                ViewAction::make()->label(__("Ko'rish")),
            ])
            ->emptyStateHeading(__("Hali mashina yo'q"))
            ->emptyStateDescription(__("Bu yerda siz tashrif ochgan, pasport yaratgan yoki egasi ruxsat bergan mashinalar ko'rinadi."))
            ->emptyStateIcon('heroicon-o-truck');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicles::route('/'),
            'view' => ViewVehicle::route('/{record}'),
        ];
    }

    private static function tenant(): ?Workshop
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Workshop ? $tenant : null;
    }

    public static function plateOf(Vehicle $vehicle): ?string
    {
        if ($vehicle->relationLoaded('plates')) {
            /** @var VehiclePlate|null $plate */
            $plate = $vehicle->plates->first(static fn (VehiclePlate $p): bool => $p->valid_to === null);

            return $plate?->plate;
        }

        return $vehicle->currentPlate()?->plate;
    }
}
