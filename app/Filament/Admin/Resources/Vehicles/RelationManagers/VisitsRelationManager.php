<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vehicles\RelationManagers;

use App\Filament\Admin\Resources\ServiceVisits\ServiceVisitResource;
use App\Models\ServiceVisit;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mashinaning xizmat tarixi — faqat o'qish.
 */
final class VisitsRelationManager extends RelationManager
{
    protected static string $relationship = 'visits';

    protected static ?string $title = 'Xizmat tarixi';

    protected static ?string $modelLabel = 'tashrif';

    protected static ?string $pluralModelLabel = 'tashriflar';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(ServiceVisitResource::eagerRelations()))
            ->columns(ServiceVisitResource::tableColumns(withVehicle: false))
            ->filters(ServiceVisitResource::tableFilters())
            ->headerActions([])
            ->recordActions([
                Action::make('open')
                    ->label('Ko‘rish')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (ServiceVisit $record): string => ServiceVisitResource::getUrl('view', ['record' => $record])),
            ])
            ->recordUrl(fn (ServiceVisit $record): string => ServiceVisitResource::getUrl('view', ['record' => $record]))
            ->toolbarActions([])
            ->defaultSort('visit_date', 'desc')
            ->striped()
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading('Tashriflar yo‘q')
            ->emptyStateDescription('Bu mashina bo‘yicha hali xizmat yozuvi kiritilmagan.');
    }
}
