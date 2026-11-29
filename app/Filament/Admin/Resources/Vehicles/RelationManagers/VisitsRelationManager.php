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
use Illuminate\Database\Eloquent\Model;

/**
 * Mashinaning xizmat tarixi — faqat o'qish.
 */
final class VisitsRelationManager extends RelationManager
{
    protected static string $relationship = 'visits';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Xizmat tarixi');
    }

    protected static function getModelLabel(): string
    {
        return __('tashrif');
    }

    protected static function getPluralModelLabel(): string
    {
        return __('tashriflar');
    }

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
                    ->label(__('Ko‘rish'))
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (ServiceVisit $record): string => ServiceVisitResource::getUrl('view', ['record' => $record])),
            ])
            ->recordUrl(fn (ServiceVisit $record): string => ServiceVisitResource::getUrl('view', ['record' => $record]))
            ->toolbarActions([])
            ->defaultSort('visit_date', 'desc')
            ->striped()
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading(__('Tashriflar yo‘q'))
            ->emptyStateDescription(__('Bu mashina bo‘yicha hali xizmat yozuvi kiritilmagan.'));
    }
}
