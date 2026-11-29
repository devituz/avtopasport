<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Widgets;

use App\Enums\VisitStatus;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Support\Fmt;
use App\Models\ServiceVisit;
use App\Models\Workshop;
use Filament\Facades\Filament;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * So'nggi 10 tashrif.
 */
final class LatestVisits extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        /** @var Workshop|null $workshop */
        $workshop = Filament::getTenant();

        return $table
            ->heading(__("So'nggi 10 tashrif"))
            ->query(
                ServiceVisit::query()
                    ->where('workshop_id', $workshop?->getKey() ?? 0)
                    ->with(['vehicle', 'creator'])
                    ->latest('id')
                    ->limit(10)
            )
            ->paginated(false)
            ->striped()
            ->columns([
                TextColumn::make('visit_date')
                    ->label(__('Sana'))
                    ->date('d.m.Y'),
                TextColumn::make('vehicle.vin')
                    ->label(__('Mashina'))
                    ->formatStateUsing(static fn (ServiceVisit $record): string => $record->vehicle->brand.' '.$record->vehicle->model)
                    ->description(static fn (ServiceVisit $record): string => $record->vehicle->vin)
                    ->fontFamily('mono'),
                TextColumn::make('odometer_km')
                    ->label(__('Probeg'))
                    ->formatStateUsing(static fn (mixed $state): string => Fmt::number($state))
                    ->suffix(__(' km'))
                    ->color(static fn (ServiceVisit $record): ?string => $record->odometer_anomaly ? 'danger' : null),
                IconColumn::make('odometer_anomaly')
                    ->label(__('Anomaliya'))
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-minus')
                    ->trueColor('danger')
                    ->falseColor('gray'),
                TextColumn::make('status')
                    ->label(__('Holat'))
                    ->badge()
                    ->formatStateUsing(static fn (VisitStatus $state): string => $state->label())
                    ->color(static fn (VisitStatus $state): string => $state->color()),
                TextColumn::make('creator.name')
                    ->label(__('Usta'))
                    ->toggleable(),
            ])
            ->recordUrl(static fn (ServiceVisit $record): string => ServiceVisitResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__("Hali tashrif yo'q"))
            ->emptyStateDescription(__('Mashinani topib, birinchi tashrifni oching.'))
            ->emptyStateIcon('heroicon-o-wrench-screwdriver');
    }
}
