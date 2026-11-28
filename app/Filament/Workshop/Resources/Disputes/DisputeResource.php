<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Disputes;

use App\Actions\Disputes\RespondDispute;
use App\Enums\DisputeStatus;
use App\Filament\Workshop\Resources\Disputes\Pages\ListDisputes;
use App\Filament\Workshop\Resources\Disputes\Pages\ViewDispute;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\Dispute;
use App\Models\User;
use App\Models\Workshop;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Ustaxona tashriflariga ochilgan nizolar. Admin javob yozadi (RespondDispute), hal qilish — moderatorda.
 */
final class DisputeResource extends Resource
{
    protected static ?string $model = Dispute::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = 'Ish';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'nizo';

    protected static ?string $pluralModelLabel = 'Nizolar';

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
     * @return Builder<Dispute>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();
        $workshopId = $tenant instanceof Workshop ? (int) $tenant->getKey() : 0;

        return Dispute::query()
            ->whereHas('visit', static fn (Builder $q) => $q->where('workshop_id', $workshopId))
            ->with(['visit', 'visit.vehicle', 'opener', 'resolver']);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::getEloquentQuery()->where('status', DisputeStatus::Open->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Javob kutayotgan nizolar';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nizo')
                ->icon('heroicon-o-scale')
                ->columns(['default' => 1, 'sm' => 2])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('status')
                        ->label('Holat')
                        ->badge()
                        ->formatStateUsing(static fn (DisputeStatus $state): string => $state->label())
                        ->color(static fn (DisputeStatus $state): string => $state->color()),
                    TextEntry::make('created_at')
                        ->label('Ochilgan')
                        ->dateTime('d.m.Y H:i'),
                    TextEntry::make('visit.visit_date')
                        ->label('Tashrif')
                        ->date('d.m.Y')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(static fn (Dispute $record): string => ServiceVisitResource::getUrl('view', ['record' => $record->visit]))
                        ->color('primary'),
                    TextEntry::make('visit.vehicle.vin')
                        ->label('Mashina')
                        ->formatStateUsing(static fn (Dispute $record): string => $record->visit->vehicle->brand.' '.$record->visit->vehicle->model.' · '.$record->visit->vehicle->vin)
                        ->fontFamily(FontFamily::Mono),
                    TextEntry::make('reason')
                        ->label("Egasining e'tirozi")
                        ->columnSpanFull(),
                    TextEntry::make('workshop_response')
                        ->label('Ustaxona javobi')
                        ->placeholder('Hali javob yozilmagan')
                        ->columnSpanFull(),
                    TextEntry::make('resolution_note')
                        ->label('Moderator qarori')
                        ->placeholder('—')
                        ->columnSpanFull(),
                    TextEntry::make('resolved_at')
                        ->label('Hal qilingan')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('—'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('created_at')
                    ->label('Ochilgan')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('visit.vehicle.vin')
                    ->label('Mashina')
                    ->formatStateUsing(static fn (Dispute $record): string => $record->visit->vehicle->brand.' '.$record->visit->vehicle->model)
                    ->description(static fn (Dispute $record): string => $record->visit->vehicle->vin),
                TextColumn::make('visit.visit_date')
                    ->label('Tashrif sanasi')
                    ->date('d.m.Y'),
                TextColumn::make('reason')
                    ->label("E'tiroz")
                    ->limit(60)
                    ->wrap()
                    ->tooltip(static fn (Dispute $record): string => (string) $record->reason),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(static fn (DisputeStatus $state): string => $state->label())
                    ->color(static fn (DisputeStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Holat')
                    ->options(DisputeStatus::options()),
            ])
            ->recordActions([
                ViewAction::make()->label("Ko'rish"),
                self::respondAction(),
            ])
            ->emptyStateHeading("Nizo yo'q")
            ->emptyStateDescription("Egalar tasdiqlangan yozuvga 30 kun ichida e'tiroz bildirsa, shu yerda ko'rinadi.")
            ->emptyStateIcon('heroicon-o-scale');
    }

    public static function respondAction(): Action
    {
        return Action::make('respond')
            ->label('Javob yozish')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('primary')
            ->authorize('respond')
            ->modalHeading('Nizoga ustaxona javobi')
            ->modalDescription('Javob egasiga va moderatorga ko\'rinadi. Moderator yakuniy qaror chiqaradi.')
            ->modalSubmitActionLabel('Yuborish')
            ->schema([
                Textarea::make('response')
                    ->label('Javob')
                    ->required()
                    ->minLength(10)
                    ->maxLength(5000)
                    ->rows(5),
            ])
            ->action(static function (Dispute $record, array $data): void {
                Gate::authorize('respond', $record);

                /** @var User $user */
                $user = Auth::user();

                DomainGuard::run(static fn (): Dispute => app(RespondDispute::class)->handle($user, $record, (string) $data['response']));

                $record->refresh();

                Notification::make()->success()->title('Javob yuborildi')->send();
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
