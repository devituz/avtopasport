<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AuditLogs;

use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Admin\Support\AdminUi;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Audit jurnali — append-only, faqat o'qish.
 */
final class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Tizim';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'audit yozuvi';

    protected static ?string $pluralModelLabel = 'Audit jurnali';

    protected static bool $isGloballySearchable = false;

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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('actor');
    }

    public static function entityLabel(?string $type): string
    {
        if ($type === null || $type === '') {
            return '—';
        }

        // Morph map qisqa nomlari (AppServiceProvider::MORPH_MAP); eski yozuvlarda to'liq klass nomi bo'lishi mumkin.
        $key = str_contains($type, '\\') ? Str::snake(class_basename($type)) : $type;

        return match ($key) {
            'user' => 'Foydalanuvchi',
            'workshop' => 'Ustaxona',
            'workshop_member' => 'Ustaxona a‘zosi',
            'vehicle' => 'Mashina',
            'vehicle_plate' => 'Davlat raqami',
            'ownership' => 'Egalik',
            'ownership_transfer' => 'Egalik o‘tkazmasi',
            'service_visit' => 'Tashrif',
            'service_item' => 'Ish',
            'service_evidence' => 'Dalil',
            'vehicle_access_grant' => 'Kirish ruxsati',
            'share_link' => 'Ulashish havolasi',
            'dispute' => 'Nizo',
            'audit_log' => 'Audit yozuvi',
            default => $key,
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Hodisa')
                ->icon(Heroicon::OutlinedFingerPrint)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        TextEntry::make('action')->label('Amal')->badge()->color('primary')->fontFamily('mono'),
                        TextEntry::make('entity_type')
                            ->label('Obyekt')
                            ->formatStateUsing(fn (?string $state, AuditLog $record): string => self::entityLabel($state).' #'.$record->entity_id),
                        TextEntry::make('created_at')->label('Vaqt')->dateTime('d.m.Y H:i:s'),
                        TextEntry::make('actor.name')
                            ->label('Bajaruvchi')
                            ->helperText(fn (AuditLog $record): string => (string) $record->actor?->phone)
                            ->placeholder('Tizim'),
                        TextEntry::make('ip')->label('IP')->fontFamily('mono')->placeholder('—'),
                        TextEntry::make('user_agent')->label('Brauzer')->limit(80)->placeholder('—')
                            ->tooltip(fn (AuditLog $record): ?string => $record->user_agent),
                    ]),
                ]),
            Section::make('O‘zgarishlar')
                ->icon(Heroicon::OutlinedCodeBracket)
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextEntry::make('old_values')
                            ->label('Oldingi qiymatlar')
                            ->state(fn (AuditLog $record): string => AdminUi::jsonBlock($record->old_values))
                            ->html(),
                        TextEntry::make('new_values')
                            ->label('Yangi qiymatlar')
                            ->state(fn (AuditLog $record): string => AdminUi::jsonBlock($record->new_values))
                            ->html(),
                    ]),
                ]),
            Section::make('Hash zanjiri')
                ->icon(Heroicon::OutlinedLink)
                ->description('Har yozuv oldingisining hash’iga bog‘langan. Butunlikni tekshirish: php artisan audit:verify')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    TextEntry::make('prev_hash')->label('Oldingi hash')->fontFamily('mono')->copyable()->placeholder('Zanjir boshi'),
                    TextEntry::make('hash')->label('Hash')->fontFamily('mono')->copyable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('created_at')->label('Vaqt')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('action')->label('Amal')->badge()->color('primary')->fontFamily('mono')->searchable(),
                TextColumn::make('entity_type')
                    ->label('Obyekt')
                    ->formatStateUsing(fn (?string $state, AuditLog $record): string => self::entityLabel($state).' #'.$record->entity_id),
                TextColumn::make('actor.name')->label('Bajaruvchi')->placeholder('Tizim')->searchable(),
                TextColumn::make('ip')->label('IP')->fontFamily('mono')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('hash')->label('Hash')->fontFamily('mono')->limit(12)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Amal')
                    ->options(fn (): array => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all())
                    ->searchable(),
                SelectFilter::make('entity_type')
                    ->label('Obyekt turi')
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('entity_type')
                        ->pluck('entity_type')
                        ->mapWithKeys(fn (string $type): array => [$type => self::entityLabel($type)])
                        ->all()),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label('Dan')->native(false)->displayFormat('d.m.Y'),
                        DatePicker::make('until')->label('Gacha')->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('id', 'desc')
            ->striped()
            ->deferLoading()
            ->emptyStateIcon(Heroicon::OutlinedFingerPrint)
            ->emptyStateHeading('Audit yozuvlari yo‘q')
            ->emptyStateDescription('Har bir muhim amal shu jurnalga yoziladi.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
