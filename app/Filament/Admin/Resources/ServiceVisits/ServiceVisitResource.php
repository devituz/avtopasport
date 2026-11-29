<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ServiceVisits;

use App\Enums\VisitStatus;
use App\Filament\Admin\Resources\ServiceVisits\Pages\ListServiceVisits;
use App\Filament\Admin\Resources\ServiceVisits\Pages\ViewServiceVisit;
use App\Filament\Admin\Resources\Vehicles\VehicleResource;
use App\Filament\Admin\Resources\Workshops\WorkshopResource;
use App\Filament\Admin\Support\AdminUi;
use App\Http\Resources\VisitResource;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\Workshop;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

/**
 * Xizmat tashriflari — admin panelda faqat o'qish uchun (create/edit/delete yo'q).
 */
final class ServiceVisitResource extends Resource
{
    protected static ?string $model = ServiceVisit::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 20;

    protected static bool $isGloballySearchable = false;

    public static function getNavigationGroup(): string
    {
        return __('Reyestr');
    }

    public static function getModelLabel(): string
    {
        return __('tashrif');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Xizmat tashriflari');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Jadval va trust hisoblash uchun kerakli munosabatlar (strict mode: lazy loading yo'q).
     *
     * @return list<string>
     */
    public static function eagerRelations(): array
    {
        return ['vehicle', 'workshop', 'creator', 'evidence', 'disputes', 'correction'];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(self::eagerRelations());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Tashrif'))
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 4])->schema([
                        TextEntry::make('status')
                            ->label(__('Holat'))
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('visit_date')->label(__('Sana'))->date('d.m.Y'),
                        TextEntry::make('odometer_km')
                            ->label(__('Probeg'))
                            ->formatStateUsing(fn (mixed $state): string => number_format((int) $state, 0, '.', ' ').' '.__('km'))
                            ->color(fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null)
                            ->weight('bold'),
                        TextEntry::make('public_id')->label(__('ID'))->fontFamily('mono')->copyable(),
                        TextEntry::make('vehicle.vin')
                            ->label(__('Mashina'))
                            ->fontFamily('mono')
                            ->helperText(fn (ServiceVisit $record): string => trim("{$record->vehicle?->brand} {$record->vehicle?->model} {$record->vehicle?->year}"))
                            ->url(fn (ServiceVisit $record): ?string => $record->vehicle !== null
                                ? VehicleResource::getUrl('view', ['record' => $record->vehicle])
                                : null),
                        TextEntry::make('workshop.name')
                            ->label(__('Ustaxona'))
                            ->helperText(fn (ServiceVisit $record): string => (string) AdminUi::label($record->workshop?->status))
                            ->url(fn (ServiceVisit $record): ?string => $record->workshop !== null
                                ? WorkshopResource::getUrl('view', ['record' => $record->workshop])
                                : null),
                        TextEntry::make('creator.name')->label(__('Usta'))->placeholder('—'),
                        TextEntry::make('confirmer.name')->label(__('Tasdiqlagan'))->placeholder('—'),
                    ]),
                ]),
            Section::make(__('Ishonch'))
                ->icon(Heroicon::OutlinedShieldCheck)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 2, 'md' => 4])->schema([
                        TextEntry::make('trust_score')
                            ->label(__('Ishonch bali'))
                            ->state(fn (ServiceVisit $record): int => AdminUi::trust($record)->score)
                            ->badge()
                            ->color(fn (ServiceVisit $record): string => AdminUi::trust($record)->level->color()),
                        TextEntry::make('trust_level')
                            ->label(__('Daraja'))
                            ->state(fn (ServiceVisit $record): string => AdminUi::trust($record)->level->label())
                            ->badge()
                            ->color(fn (ServiceVisit $record): string => AdminUi::trust($record)->level->color()),
                        IconEntry::make('odometer_anomaly')->label(__('Probeg anomaliyasi'))->boolean()
                            ->trueIcon(Heroicon::OutlinedExclamationTriangle)->trueColor('danger')
                            ->falseIcon(Heroicon::OutlinedCheckCircle)->falseColor('success'),
                        IconEntry::make('entered_late')->label(__('Kech kiritilgan'))->boolean()
                            ->trueIcon(Heroicon::OutlinedClock)->trueColor('warning')
                            ->falseIcon(Heroicon::OutlinedCheckCircle)->falseColor('success'),
                        IconEntry::make('self_confirmed')->label(__('O‘zi tasdiqlagan'))->boolean()
                            ->trueColor('warning')->falseColor('success'),
                        TextEntry::make('owner_ack_at')->label(__('Ega tasdiqladi'))->dateTime('d.m.Y H:i')->placeholder(__('Yo‘q')),
                        TextEntry::make('trust_flags')
                            ->label(__('Omillar'))
                            ->state(fn (ServiceVisit $record): array => array_map(
                                static fn (string $flag): string => AdminUi::flagLabel($flag),
                                AdminUi::trust($record)->flags,
                            ))
                            ->badge()
                            ->color('gray')
                            ->placeholder(__('Ogohlantirish yo‘q'))
                            ->columnSpan(['default' => 2, 'md' => 2]),
                    ]),
                ]),
            Section::make(__('Bajarilgan ishlar'))
                ->icon(Heroicon::OutlinedWrench)
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('items')
                        ->label(__('Bajarilgan ishlar'))
                        ->hiddenLabel()
                        ->schema([
                            TextEntry::make('category')->label(__('Kategoriya'))
                                ->badge()
                                ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                                ->color('info'),
                            TextEntry::make('action')->label(__('Amal'))
                                ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state)),
                            TextEntry::make('description')->label(__('Tavsif'))->columnSpan(2),
                            TextEntry::make('part_name')->label(__('Detal'))->placeholder('—'),
                            TextEntry::make('part_number')->label(__('Detal raqami'))->fontFamily('mono')->placeholder('—'),
                            TextEntry::make('quantity')->label(__('Soni'))
                                ->formatStateUsing(fn (mixed $state): string => rtrim(rtrim(number_format((float) $state, 2, '.', ' '), '0'), '.')),
                            TextEntry::make('price')->label(__('Birlik narxi'))
                                ->formatStateUsing(fn (mixed $state): string => number_format((int) $state, 0, '.', ' ').' '.__('so‘m'))
                                ->placeholder('—'),
                            TextEntry::make('line_total')->label(__('Summa (soni × narx)'))
                                ->state(fn (ServiceItem $record): ?int => VisitResource::lineTotal($record))
                                ->formatStateUsing(fn (mixed $state): string => number_format((int) $state, 0, '.', ' ').' '.__('so‘m'))
                                ->weight(FontWeight::SemiBold)
                                ->placeholder('—'),
                        ])
                        ->columns(['default' => 2, 'md' => 4])
                        ->placeholder(__('Ishlar kiritilmagan')),
                    TextEntry::make('items_total')
                        ->label(__('Jami'))
                        ->state(fn (ServiceVisit $record): ?int => $record->items->contains(fn (ServiceItem $i): bool => $i->price !== null)
                            ? (int) $record->items->sum(fn (ServiceItem $i): int => VisitResource::lineTotal($i) ?? 0)
                            : null)
                        ->formatStateUsing(fn (mixed $state): string => number_format((int) $state, 0, '.', ' ').' '.__('so‘m'))
                        ->weight(FontWeight::Bold)
                        ->placeholder('—'),
                ]),
            Section::make(__('Dalillar'))
                ->icon(Heroicon::OutlinedPaperClip)
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    RepeatableEntry::make('evidence')
                        ->label(__('Dalillar'))
                        ->hiddenLabel()
                        ->schema([
                            TextEntry::make('type')->label(__('Turi'))->badge()
                                ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                                ->color(fn (mixed $state): string => AdminUi::color($state)),
                            TextEntry::make('original_name')->label(__('Fayl'))
                                ->url(fn (ServiceEvidence $record): ?string => Route::has('evidence.show')
                                    ? route('evidence.show', $record)
                                    : null, shouldOpenInNewTab: true),
                            TextEntry::make('size')->label(__('Hajm'))
                                ->formatStateUsing(fn (mixed $state): string => number_format(((int) $state) / 1024, 0, '.', ' ').' KB'),
                            TextEntry::make('sha256')->label(__('SHA-256'))->fontFamily('mono')->copyable()
                                ->limit(16)->tooltip(fn (ServiceEvidence $record): string => (string) $record->sha256),
                        ])
                        ->columns(['default' => 2, 'md' => 4])
                        ->placeholder(__('Dalil yuklanmagan')),
                ]),
            Section::make(__('Izohlar va vaqtlar'))
                ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('workshop_note')->label(__('Ustaxona izohi'))->placeholder('—')->columnSpan(['md' => 3]),
                        TextEntry::make('owner_note')->label(__('Ega izohi'))->placeholder('—'),
                        TextEntry::make('rejected_reason')->label(__('Rad etish sababi'))->placeholder('—'),
                        TextEntry::make('amends.public_id')
                            ->label(__('Tuzatilgan yozuv'))
                            ->fontFamily('mono')
                            ->placeholder('—')
                            ->url(fn (ServiceVisit $record): ?string => $record->amends !== null
                                ? self::getUrl('view', ['record' => $record->amends])
                                : null),
                        TextEntry::make('created_at')->label(__('Kiritilgan'))->dateTime('d.m.Y H:i'),
                        TextEntry::make('submitted_at')->label(__('Yuborilgan'))->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('confirmed_at')->label(__('Tasdiqlangan'))->dateTime('d.m.Y H:i')->placeholder('—'),
                    ]),
                ]),
        ]);
    }

    /**
     * Jadval ustunlari — VehicleResource'ning tashriflar relation manager'i ham ishlatadi.
     *
     * @return list<TextColumn|IconColumn>
     */
    public static function tableColumns(bool $withVehicle = true): array
    {
        $columns = [
            TextColumn::make('visit_date')->label(__('Sana'))->date('d.m.Y')->sortable(),
        ];

        if ($withVehicle) {
            $columns[] = TextColumn::make('vehicle.vin')
                ->label(__('Mashina'))
                ->fontFamily('mono')
                ->searchable()
                ->description(fn (ServiceVisit $record): string => trim("{$record->vehicle?->brand} {$record->vehicle?->model}"));
        }

        return [
            ...$columns,
            TextColumn::make('workshop.name')->label(__('Ustaxona'))->searchable()->toggleable(),
            TextColumn::make('odometer_km')
                ->label(__('Probeg'))
                ->formatStateUsing(fn (mixed $state): string => number_format((int) $state, 0, '.', ' ').' '.__('km'))
                ->sortable()
                ->color(fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null),
            TextColumn::make('status')
                ->label(__('Holat'))
                ->badge()
                ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                ->color(fn (mixed $state): string => AdminUi::color($state)),
            TextColumn::make('trust')
                ->label(__('Ishonch'))
                ->state(fn (ServiceVisit $record): string => AdminUi::trust($record)->score.' · '.AdminUi::trust($record)->level->label())
                ->badge()
                ->color(fn (ServiceVisit $record): string => AdminUi::trust($record)->level->color()),
            IconColumn::make('odometer_anomaly')
                ->label(__('Anomaliya'))
                ->boolean()
                ->trueIcon(Heroicon::OutlinedExclamationTriangle)
                ->trueColor('danger')
                ->falseIcon(Heroicon::OutlinedMinus)
                ->falseColor('gray')
                ->alignCenter(),
            IconColumn::make('entered_late')
                ->label(__('Kech'))
                ->boolean()
                ->trueIcon(Heroicon::OutlinedClock)
                ->trueColor('warning')
                ->falseIcon(Heroicon::OutlinedMinus)
                ->falseColor('gray')
                ->alignCenter()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('created_at')->label(__('Kiritilgan'))->dateTime('d.m.Y H:i')->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    /**
     * @return list<SelectFilter|TernaryFilter|Filter>
     */
    public static function tableFilters(bool $withWorkshop = true): array
    {
        $filters = [
            SelectFilter::make('status')->label(__('Holat'))->options(VisitStatus::options())->multiple(),
            TernaryFilter::make('odometer_anomaly')->label(__('Probeg anomaliyasi'))
                ->trueLabel(__('Faqat anomaliyali'))->falseLabel(__('Anomaliyasiz')),
            TernaryFilter::make('entered_late')->label(__('Kech kiritilgan'))
                ->trueLabel(__('Ha'))->falseLabel(__('Yo‘q')),
        ];

        if ($withWorkshop) {
            $filters[] = SelectFilter::make('workshop_id')
                ->label(__('Ustaxona'))
                ->options(fn (): array => Workshop::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable();
        }

        return $filters;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(self::tableColumns())
            ->filters(self::tableFilters())
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('visit_date', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading(__('Tashriflar topilmadi'))
            ->emptyStateDescription(__('Ustaxonalar tashrif kiritgach shu yerda ko‘rinadi. Filtrlarni tekshiring.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceVisits::route('/'),
            'view' => ViewServiceVisit::route('/{record}'),
        ];
    }
}
