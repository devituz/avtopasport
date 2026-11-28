<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Ownerships;

use App\Actions\Ownership\VerifyOwnership;
use App\Enums\OwnershipStatus;
use App\Filament\Admin\Resources\Ownerships\Pages\ListOwnerships;
use App\Filament\Admin\Resources\Ownerships\Pages\ViewOwnership;
use App\Filament\Admin\Resources\Vehicles\VehicleResource;
use App\Filament\Admin\Support\AdminUi;
use App\Models\Ownership;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Egalik da'volari — moderator tasdiqlaydi yoki rad etadi (VerifyOwnership).
 */
final class OwnershipResource extends Resource
{
    protected static ?string $model = Ownership::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Moderatsiya';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'egalik';

    protected static ?string $pluralModelLabel = 'Egaliklar';

    protected static bool $isGloballySearchable = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::pendingQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Tasdiq kutayotgan egalik da‘volari';
    }

    /**
     * @return Builder<Ownership>
     */
    public static function pendingQuery(): Builder
    {
        return Ownership::query()
            ->where('status', OwnershipStatus::PendingVerification->value)
            ->whereNull('ended_at');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['vehicle', 'user', 'verifier']);
    }

    public static function isPending(Ownership $record): bool
    {
        return $record->status === OwnershipStatus::PendingVerification && $record->ended_at === null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Egalik da‘vosi')
                ->icon(Heroicon::OutlinedIdentification)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('status')
                            ->label('Holat')
                            ->badge()
                            ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                            ->color(fn (mixed $state): string => AdminUi::color($state)),
                        TextEntry::make('vehicle.vin')
                            ->label('Mashina')
                            ->fontFamily('mono')
                            ->helperText(fn (Ownership $record): string => trim("{$record->vehicle?->brand} {$record->vehicle?->model} {$record->vehicle?->year}"))
                            ->url(fn (Ownership $record): ?string => $record->vehicle !== null
                                ? VehicleResource::getUrl('view', ['record' => $record->vehicle])
                                : null),
                        TextEntry::make('user.name')
                            ->label('Da‘vogar')
                            ->helperText(fn (Ownership $record): string => (string) $record->user?->phone),
                        TextEntry::make('started_at')->label('Boshlangan')->dateTime('d.m.Y H:i'),
                        TextEntry::make('ended_at')->label('Tugagan')->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('verification_doc_path')
                            ->label('Texpasport hujjati')
                            ->formatStateUsing(fn (): string => 'Hujjatni ochish')
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->color('primary')
                            ->url(fn (Ownership $record): ?string => self::documentUrl($record), shouldOpenInNewTab: true)
                            ->placeholder('Yuklanmagan'),
                        TextEntry::make('verifier.name')->label('Ko‘rib chiqqan')->placeholder('—'),
                        TextEntry::make('verified_at')->label('Ko‘rib chiqilgan sana')->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('rejection_reason')->label('Rad etish sababi')->placeholder('—'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('vehicle.vin')
                    ->label('Mashina')
                    ->fontFamily('mono')
                    ->searchable()
                    ->description(fn (Ownership $record): string => trim("{$record->vehicle?->brand} {$record->vehicle?->model}")),
                TextColumn::make('user.name')
                    ->label('Da‘vogar')
                    ->searchable()
                    ->description(fn (Ownership $record): string => (string) $record->user?->phone),
                TextColumn::make('status')
                    ->label('Holat')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): ?string => AdminUi::label($state))
                    ->color(fn (mixed $state): string => AdminUi::color($state)),
                IconColumn::make('has_document')
                    ->label('Hujjat')
                    ->state(fn (Ownership $record): bool => self::hasDocument($record))
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedDocumentCheck)
                    ->falseIcon(Heroicon::OutlinedDocumentMinus)
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->tooltip(fn (Ownership $record): string => self::hasDocument($record) ? 'Texpasport yuklangan' : 'Texpasport yuklanmagan')
                    ->alignCenter(),
                TextColumn::make('started_at')->label('Boshlangan')->dateTime('d.m.Y')->sortable(),
                TextColumn::make('verifier.name')->label('Ko‘rib chiqqan')->placeholder('—')->toggleable(),
                TextColumn::make('verified_at')->label('Ko‘rib chiqilgan')->dateTime('d.m.Y')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Holat')
                    ->options(OwnershipStatus::options()),
                TernaryFilter::make('has_document')
                    ->label('Texpasport hujjati')
                    ->placeholder('Hammasi')
                    ->trueLabel('Yuklangan')
                    ->falseLabel('Yuklanmagan')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('verification_doc_path'),
                        false: fn (Builder $query): Builder => $query->whereNull('verification_doc_path'),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                self::documentAction(),
                self::approveAction(),
                self::rejectAction(),
            ])
            ->toolbarActions([])
            ->defaultSort('started_at', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedIdentification)
            ->emptyStateHeading('Egalik da‘volari yo‘q')
            ->emptyStateDescription('Egalar mashinani biriktirganda da‘vo shu yerga tushadi.');
    }

    public static function hasDocument(Ownership $record): bool
    {
        return filled($record->verification_doc_path);
    }

    /**
     * Himoyalangan hujjat havolasi (OwnershipDocumentController — faqat moderator).
     */
    public static function documentUrl(Ownership $record): ?string
    {
        return self::hasDocument($record)
            ? route('ownership.document.show', ['ownership' => $record->getKey()])
            : null;
    }

    public static function documentAction(): Action
    {
        return Action::make('document')
            ->label('Hujjat')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->authorize('viewDocument')
            ->visible(fn (Ownership $record): bool => self::hasDocument($record))
            ->url(fn (Ownership $record): ?string => self::documentUrl($record), shouldOpenInNewTab: true);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Tasdiqlash')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize('verify')
            ->visible(fn (Ownership $record): bool => self::isPending($record))
            ->requiresConfirmation()
            ->modalHeading(fn (Ownership $record): string => self::hasDocument($record)
                ? 'Egalikni tasdiqlash'
                : 'Hujjatsiz tasdiqlaysizmi?')
            ->modalDescription(fn (Ownership $record): string => self::hasDocument($record)
                ? 'Texpasportdagi VIN va egasi da‘vogarga mos kelishini tekshirdingizmi? Mashina pasporti "tasdiqlangan" holatiga o‘tadi.'
                : 'Diqqat: da‘vogar texpasport suratini yuklamagan. Egalikni boshqa yo‘l bilan tekshirgan bo‘lsangizgina tasdiqlang — mashina pasporti "tasdiqlangan" holatiga o‘tadi va bu audit jurnaliga yoziladi.')
            ->modalIcon(fn (Ownership $record): Heroicon => self::hasDocument($record)
                ? Heroicon::OutlinedCheckCircle
                : Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor(fn (Ownership $record): string => self::hasDocument($record) ? 'success' : 'warning')
            ->modalSubmitActionLabel(fn (Ownership $record): string => self::hasDocument($record) ? 'Tasdiqlash' : 'Hujjatsiz tasdiqlash')
            ->action(function (Ownership $record): void {
                AdminUi::run(
                    static fn () => app(VerifyOwnership::class)->handle(AdminUi::actor(), $record, true),
                    'Egalik tasdiqlandi',
                );
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Rad etish')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('verify')
            ->visible(fn (Ownership $record): bool => self::isPending($record))
            ->modalHeading('Egalik da‘vosini rad etish')
            ->modalDescription('Da‘vo yopiladi. Boshqa joriy egasi bo‘lmasa, mashina yana egasiz holatga qaytadi.')
            ->modalSubmitActionLabel('Rad etish')
            ->schema([
                Textarea::make('reason')
                    ->label('Sabab')
                    ->helperText('Foydalanuvchiga ko‘rsatiladi.')
                    ->required()
                    ->minLength(5)
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->action(function (Ownership $record, array $data): void {
                AdminUi::run(
                    static fn () => app(VerifyOwnership::class)->handle(AdminUi::actor(), $record, false, (string) $data['reason']),
                    'Da‘vo rad etildi',
                );
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOwnerships::route('/'),
            'view' => ViewOwnership::route('/{record}'),
        ];
    }
}
