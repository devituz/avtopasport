<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\Disputes\DisputeResource;
use App\Filament\Admin\Support\AdminUi;
use App\Models\Dispute;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Dashboard: moderator qarorini kutayotgan nizolar.
 */
final class OpenDisputes extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return DisputeResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Ochiq nizolar')
            ->description('Egalar e‘tiroz bildirgan tashriflar — eng eskisi birinchi.')
            ->query(fn () => DisputeResource::openQuery()->with(DisputeResource::eagerRelations()))
            ->defaultSort('created_at', 'asc')
            ->columns([
                TextColumn::make('visit.vehicle.vin')
                    ->label('Mashina')
                    ->fontFamily('mono')
                    ->description(fn (Dispute $record): string => DisputeResource::visitSummary($record)),
                TextColumn::make('visit.workshop.name')->label('Ustaxona'),
                TextColumn::make('reason')->label('E‘tiroz')->limit(50)->wrap()
                    ->tooltip(fn (Dispute $record): string => (string) $record->reason),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                TextColumn::make('created_at')->label('Ochilgan')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Ko‘rish')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (Dispute $record): string => DisputeResource::getUrl('view', ['record' => $record])),
                DisputeResource::resolveAction(),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->emptyStateHeading('Ochiq nizo yo‘q')
            ->emptyStateDescription('Hamma e‘tirozlar ko‘rib chiqilgan.');
    }
}
