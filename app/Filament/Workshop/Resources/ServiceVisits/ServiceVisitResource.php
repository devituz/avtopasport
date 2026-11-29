<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits;

use App\Enums\DisputeStatus;
use App\Enums\EvidenceType;
use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Enums\VisitStatus;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\CreateServiceVisit;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\EditServiceVisit;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\ListServiceVisits;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\ViewServiceVisit;
use App\Filament\Workshop\Support\Fmt;
use App\Filament\Workshop\Support\TrustFlags;
use App\Http\Resources\VisitResource;
use App\Models\Dispute;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\VehiclePlate;
use App\Support\TrustResult;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use UnitEnum;
use WeakMap;

final class ServiceVisitResource extends Resource
{
    protected static ?string $model = ServiceVisit::class;

    /**
     * Filament'ning avtomatik tenant global scope'i o'chirilgan: u ServiceVisit'ga butun panel bo'ylab qo'shilib,
     * Action'lardagi so'rovlarni ham (OdometerGuard, TrustScore, boshqa ustaxonalar tarixi) joriy ustaxonaga
     * cheklab qo'yardi. Ro'yxat getEloquentQuery() da qo'lda cheklanadi.
     */
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = 'Ish';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'tashrif';

    protected static ?string $pluralModelLabel = 'Tashriflar';

    protected static ?string $slug = 'visits';

    public static function getNavigationBadge(): ?string
    {
        $tenant = Filament::getTenant();

        if ($tenant === null) {
            return null;
        }

        $count = ServiceVisit::query()
            ->where('workshop_id', $tenant->getKey())
            ->where('status', VisitStatus::Submitted->value)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Tasdiq kutayotganlar';
    }

    /**
     * Ishlayotgan (pending|verified) ustaxonaning aktiv a'zosi.
     */
    public static function canCreate(): bool
    {
        return Gate::allows('create', [ServiceVisit::class, Filament::getTenant()]);
    }

    /**
     * @return Builder<ServiceVisit>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        /** @var Builder<ServiceVisit> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->where('workshop_id', $tenant?->getKey() ?? 0)
            ->with([
                'vehicle',
                'vehicle.plates' => static fn ($q) => $q->whereNull('valid_to'),
                'creator',
                'workshop',
                'evidence',
                'disputes',
                'correction',
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Section::make('Tashrif')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->columnSpan(['lg' => 2])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextEntry::make('status')
                            ->label('Holat')
                            ->badge()
                            ->formatStateUsing(static fn (VisitStatus $state): string => $state->label())
                            ->color(static fn (VisitStatus $state): string => $state->color()),
                        TextEntry::make('visit_date')
                            ->label('Tashrif sanasi')
                            ->date('d.m.Y'),
                        TextEntry::make('odometer_km')
                            ->label('Probeg')
                            ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                            ->suffix(' km')
                            ->fontFamily(FontFamily::Mono)
                            ->color(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null)
                            ->icon(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'heroicon-o-exclamation-triangle' : null)
                            ->helperText(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'Probeg anomaliyasi: oldingi tasdiqlangan yozuvdan kam' : null),
                        TextEntry::make('creator.name')
                            ->label('Usta'),
                        TextEntry::make('confirmer.name')
                            ->label('Tasdiqlagan')
                            ->placeholder('—'),
                        TextEntry::make('created_at')
                            ->label('Kiritilgan')
                            ->dateTime('d.m.Y H:i'),
                        TextEntry::make('submitted_at')
                            ->label('Yuborilgan')
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('—'),
                        TextEntry::make('confirmed_at')
                            ->label('Tasdiqlangan')
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('—'),
                        TextEntry::make('owner_ack_at')
                            ->label('Egasi tanishgan')
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('—'),
                        IconEntry::make('entered_late')
                            ->label('Kech kiritilgan')
                            ->boolean()
                            ->trueColor('warning')
                            ->falseColor('gray'),
                        IconEntry::make('self_confirmed')
                            ->label("O'zi tasdiqlagan")
                            ->boolean()
                            ->trueColor('warning')
                            ->falseColor('gray'),
                        TextEntry::make('amends.public_id')
                            ->label('Tuzatilgan asl yozuv')
                            ->visible(static fn (ServiceVisit $record): bool => $record->amends_visit_id !== null)
                            ->formatStateUsing(static fn (): string => "Asl yozuvni ko'rish")
                            ->url(static fn (ServiceVisit $record): ?string => $record->amends !== null
                                ? self::getUrl('view', ['record' => $record->amends])
                                : null)
                            ->color('primary'),
                        TextEntry::make('correction.public_id')
                            ->label('Tuzatish yozuvi')
                            ->visible(static fn (ServiceVisit $record): bool => $record->correction !== null)
                            ->formatStateUsing(static fn (ServiceVisit $record): string => $record->correction !== null
                                ? sprintf("Tuzatish yozuvini ko'rish (%s, %s km)", $record->correction->status->label(), Fmt::number($record->correction->odometer_km))
                                : '—')
                            ->url(static fn (ServiceVisit $record): ?string => $record->correction !== null
                                && (int) $record->correction->workshop_id === (int) $record->workshop_id
                                ? self::getUrl('view', ['record' => $record->correction])
                                : null)
                            ->icon('heroicon-o-arrow-uturn-right')
                            ->color('warning'),
                        TextEntry::make('rejected_reason')
                            ->label('Qaytarilish sababi')
                            ->color('danger')
                            ->visible(static fn (ServiceVisit $record): bool => filled($record->getAttribute('rejected_reason')))
                            ->columnSpanFull(),
                        TextEntry::make('workshop_note')
                            ->label('Ustaxona izohi')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Grid::make(1)->columnSpan(['lg' => 1])->schema([
                    Section::make('Mashina')
                        ->icon('heroicon-o-truck')
                        ->schema([
                            TextEntry::make('vehicle.brand')
                                ->label('Marka / model')
                                ->formatStateUsing(static fn (ServiceVisit $record): string => sprintf('%s %s, %d', $record->vehicle->brand, $record->vehicle->model, $record->vehicle->year)),
                            TextEntry::make('vehicle.vin')
                                ->label('VIN')
                                ->fontFamily(FontFamily::Mono)
                                ->copyable()
                                ->copyMessage('Nusxalandi'),
                            TextEntry::make('plate')
                                ->label('Davlat raqami')
                                ->state(static fn (ServiceVisit $record): ?string => self::plateOf($record))
                                ->fontFamily(FontFamily::Mono)
                                ->placeholder('—'),
                        ]),
                    Section::make('Ishonch darajasi')
                        ->icon('heroicon-o-shield-check')
                        ->visible(static fn (ServiceVisit $record): bool => $record->status !== VisitStatus::Draft)
                        ->schema([
                            TextEntry::make('trust_score')
                                ->label('Ball')
                                ->state(static fn (ServiceVisit $record): string => self::trustOf($record)->score.' / 100 · '.self::trustOf($record)->level->label())
                                ->badge()
                                ->color(static fn (ServiceVisit $record): string => self::trustOf($record)->level->color()),
                            TextEntry::make('trust_flags')
                                ->label('Omillar')
                                ->state(static fn (ServiceVisit $record): array => TrustFlags::labels(self::trustOf($record)->flags))
                                ->listWithLineBreaks()
                                ->bulleted()
                                ->placeholder("Ogohlantirish yo'q"),
                        ]),
                ]),
            ])->columnSpanFull(),
            Section::make('Bajarilgan ishlar')
                ->icon('heroicon-o-wrench')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('items')
                        ->label('Bajarilgan ishlar')
                        ->hiddenLabel()
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                        ->schema([
                            TextEntry::make('category')
                                ->label('Kategoriya')
                                ->badge()
                                ->formatStateUsing(static fn (ServiceCategory $state): string => $state->label())
                                ->color(static fn (ServiceCategory $state): string => $state->color()),
                            TextEntry::make('action')
                                ->label('Harakat')
                                ->badge()
                                ->formatStateUsing(static fn (ServiceAction $state): string => $state->label())
                                ->color(static fn (ServiceAction $state): string => $state->color()),
                            TextEntry::make('description')
                                ->label('Tavsif')
                                ->columnSpan(['lg' => 2]),
                            TextEntry::make('part_name')
                                ->label('Qism')
                                ->placeholder('—'),
                            TextEntry::make('part_number')
                                ->label('Qism raqami')
                                ->fontFamily(FontFamily::Mono)
                                ->placeholder('—'),
                            TextEntry::make('quantity')
                                ->label('Soni')
                                ->formatStateUsing(static fn (mixed $state): string => Fmt::decimal($state)),
                            TextEntry::make('price')
                                ->label('Birlik narxi')
                                ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                                ->suffix(" so'm")
                                ->placeholder('—'),
                            TextEntry::make('line_total')
                                ->label('Summa (soni × narx)')
                                ->state(static fn (ServiceItem $record): ?int => VisitResource::lineTotal($record))
                                ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                                ->suffix(" so'm")
                                ->weight(FontWeight::SemiBold)
                                ->placeholder('—'),
                        ]),
                    TextEntry::make('items_total')
                        ->label('Jami')
                        ->state(static fn (ServiceVisit $record): ?int => $record->items->contains(static fn (ServiceItem $i): bool => $i->price !== null)
                            ? (int) $record->items->sum(static fn (ServiceItem $i): int => VisitResource::lineTotal($i) ?? 0)
                            : null)
                        ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                        ->suffix(" so'm")
                        ->weight(FontWeight::Bold)
                        ->placeholder('—'),
                ]),
            Section::make('Dalillar')
                ->icon('heroicon-o-photo')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    RepeatableEntry::make('evidence')
                        ->label('Dalillar')
                        ->hiddenLabel()
                        ->placeholder('Dalil yuklanmagan')
                        ->columns(['default' => 1, 'sm' => 4])
                        ->schema([
                            // ARCHITECTURE §14.3: rasm dalillar miniatyura bilan (evidence.show — policy bilan himoyalangan route).
                            ImageEntry::make('thumbnail')
                                ->label('Ko\'rinish')
                                ->hiddenLabel()
                                ->state(static fn (ServiceEvidence $record): ?string => self::evidenceUrl($record))
                                ->visible(static fn (ServiceEvidence $record): bool => str_starts_with((string) $record->mime, 'image/'))
                                ->imageHeight(96)
                                ->extraImgAttributes(static fn (ServiceEvidence $record): array => [
                                    'alt' => (string) $record->original_name,
                                    'loading' => 'lazy',
                                    'style' => 'object-fit: cover; border-radius: .75rem; max-width: 100%;',
                                ]),
                            IconEntry::make('document_icon')
                                ->label('Ko\'rinish')
                                ->hiddenLabel()
                                ->state(static fn (ServiceEvidence $record): string => (string) $record->mime)
                                ->visible(static fn (ServiceEvidence $record): bool => ! str_starts_with((string) $record->mime, 'image/'))
                                ->icon('heroicon-o-document-text')
                                ->color('gray')
                                ->size('xl'),
                            TextEntry::make('type')
                                ->label('Turi')
                                ->badge()
                                ->formatStateUsing(static fn (EvidenceType $state): string => $state->label())
                                ->color(static fn (EvidenceType $state): string => $state->color()),
                            TextEntry::make('original_name')
                                ->label('Fayl')
                                ->icon('heroicon-o-paper-clip')
                                ->url(static fn (ServiceEvidence $record): ?string => self::evidenceUrl($record), shouldOpenInNewTab: true)
                                ->color('primary'),
                            TextEntry::make('size')
                                ->label('Hajmi')
                                ->formatStateUsing(static fn (int $state): string => number_format($state / 1024, 0, '.', ' ').' KB'),
                        ]),
                ]),
            Section::make('Nizolar')
                ->icon('heroicon-o-scale')
                ->columnSpanFull()
                ->visible(static fn (ServiceVisit $record): bool => $record->disputes->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('disputes')
                        ->label('Nizolar')
                        ->hiddenLabel()
                        ->columns(['default' => 1, 'sm' => 2])
                        ->schema([
                            TextEntry::make('status')
                                ->label('Holat')
                                ->badge()
                                ->formatStateUsing(static fn (DisputeStatus $state): string => $state->label())
                                ->color(static fn (DisputeStatus $state): string => $state->color()),
                            TextEntry::make('created_at')
                                ->label('Ochilgan')
                                ->dateTime('d.m.Y H:i'),
                            TextEntry::make('reason')
                                ->label("Egasining e'tirozi")
                                ->columnSpanFull(),
                            TextEntry::make('workshop_response')
                                ->label('Ustaxona javobi')
                                ->placeholder('—')
                                ->columnSpanFull(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('visit_date', 'desc')
            ->deferLoading()
            ->striped()
            // Mobil (≤ sm): har qator karta ko'rinishida — yon aylantirishsiz (ARCHITECTURE §14.3, NFR-5).
            ->stackedOnMobile()
            ->searchPlaceholder('VIN yoki davlat raqami')
            ->columns([
                TextColumn::make('visit_date')
                    ->label('Sana')
                    ->date('d.m.Y')
                    // Usta ismi shu yerda: 1280px da ham amallar ustuni yon aylantirishsiz sig'sin.
                    ->description(static fn (ServiceVisit $record): ?string => $record->creator?->name)
                    ->sortable(),
                TextColumn::make('vehicle.vin')
                    ->label('Mashina')
                    ->formatStateUsing(static fn (ServiceVisit $record): string => $record->vehicle->brand.' '.$record->vehicle->model.' · '.$record->vehicle->year)
                    ->description(static fn (ServiceVisit $record): string => $record->vehicle->vin.(self::plateOf($record) !== null ? ' · '.self::plateOf($record) : ''))
                    ->searchable(query: static function (Builder $query, string $search): void {
                        $term = strtoupper(preg_replace('/\s+/', '', $search) ?? '');
                        $query->whereHas('vehicle', static fn (Builder $v) => $v
                            ->where('vin', 'like', '%'.$term.'%')
                            ->orWhereHas('plates', static fn (Builder $p) => $p->where('plate', 'like', '%'.$term.'%')));
                    }),
                TextColumn::make('plate')
                    ->label('Raqam')
                    ->state(static fn (ServiceVisit $record): ?string => self::plateOf($record))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('odometer_km')
                    ->label('Probeg')
                    ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                    ->suffix(' km')
                    ->sortable()
                    ->alignEnd()
                    ->color(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null)
                    ->icon(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'heroicon-o-exclamation-triangle' : null)
                    ->tooltip(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'Probeg anomaliyasi' : null),
                // Holat + ishonch bitta ustunda (ikki badge): 1280px da amallar ustuni yon aylantirishsiz sig'sin.
                TextColumn::make('status')
                    ->label('Holat · ishonch')
                    ->state(static fn (ServiceVisit $record): array => array_values(array_filter([
                        $record->status->label(),
                        $record->status === VisitStatus::Draft ? null : self::trustOf($record)->score.' · '.self::trustOf($record)->level->label(),
                    ])))
                    ->badge()
                    ->listWithLineBreaks()
                    ->color(static fn (string $state, ServiceVisit $record): string => $state === $record->status->label()
                        ? $record->status->color()
                        : self::trustOf($record)->level->color())
                    ->tooltip(static fn (ServiceVisit $record): ?string => $record->status === VisitStatus::Draft
                        ? null
                        : implode("\n", TrustFlags::labels(self::trustOf($record)->flags))),
                TextColumn::make('creator.name')
                    ->label('Usta')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('amends_visit_id')
                    ->label('Tuzatish')
                    ->state(static fn (ServiceVisit $record): ?string => $record->amends_visit_id !== null ? 'Tuzatish' : null)
                    ->badge()
                    ->color('warning')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Holat')
                    ->options(VisitStatus::options()),
                TernaryFilter::make('odometer_anomaly')
                    ->label('Probeg anomaliyasi'),
                Filter::make('mine')
                    ->label('Faqat men kiritganlar')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->where('created_by_user_id', Auth::id())),
            ])
            ->recordActions([
                ViewAction::make()->label("Ko'rish"),
                EditAction::make()->label('Tahrirlash')->iconButton()->tooltip('Tahrirlash'),
                VisitActions::submit()->iconButton(),
                VisitActions::confirm()->iconButton(),
                VisitActions::reject()->iconButton(),
            ])
            ->toolbarActions([])
            ->emptyStateHeading("Hali tashrif yo'q")
            ->emptyStateDescription('Mashinani VIN, raqam yoki QR orqali toping va tashrif oching.')
            ->emptyStateIcon('heroicon-o-wrench-screwdriver');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceVisits::route('/'),
            'create' => CreateServiceVisit::route('/create'),
            'view' => ViewServiceVisit::route('/{record}'),
            'edit' => EditServiceVisit::route('/{record}/edit'),
        ];
    }

    /**
     * Dalil fayli havolasi: EvidenceController (ServiceEvidencePolicy::view) — to'g'ridan-to'g'ri disk URL emas.
     */
    public static function evidenceUrl(ServiceEvidence $record): ?string
    {
        return Route::has('evidence.show') ? route('evidence.show', ['evidence' => $record->public_id]) : null;
    }

    public static function plateOf(ServiceVisit $record): ?string
    {
        $vehicle = $record->vehicle;

        if ($vehicle->relationLoaded('plates')) {
            /** @var VehiclePlate|null $plate */
            $plate = $vehicle->plates->first(static fn (VehiclePlate $p): bool => $p->valid_to === null);

            return $plate?->plate;
        }

        return $vehicle->currentPlate()?->plate;
    }

    /** @var WeakMap<ServiceVisit, array{0: string, 1: TrustResult}>|null */
    private static ?WeakMap $trustCache = null;

    /**
     * Bitta render ichida TrustScore qayta-qayta hisoblanmasin (jadval ustuni rang/tooltip/holat uchun 3 marta chaqiradi).
     */
    public static function trustOf(ServiceVisit $record): TrustResult
    {
        self::$trustCache ??= new WeakMap;

        $signature = implode('|', [
            $record->status->value,
            (string) $record->updated_at?->getTimestamp(),
            (string) $record->owner_ack_at?->getTimestamp(),
            $record->relationLoaded('disputes') ? $record->disputes->map(static fn (Dispute $d): string => $d->status->value)->implode(',') : '',
            $record->relationLoaded('evidence') ? (string) $record->evidence->count() : '',
        ]);

        $cached = self::$trustCache[$record] ?? null;

        if ($cached !== null && $cached[0] === $signature) {
            return $cached[1];
        }

        $result = $record->trust();
        self::$trustCache[$record] = [$signature, $result];

        return $result;
    }

    /**
     * Joriy foydalanuvchi.
     */
    public static function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
