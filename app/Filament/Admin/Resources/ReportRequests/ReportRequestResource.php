<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ReportRequests;

use App\Enums\ReportRequestStatus;
use App\Filament\Admin\Resources\ReportRequests\Pages\ListReportRequests;
use App\Models\ReportRequest;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use App\Support\Pricing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * To'lovlar: ulashilgan havola (shaxs / bank) va bank VIN so'rovlari. «To'lov qildim» — foydalanuvchi so'zi,
 * pul tushganini admin tekshiradi; kelmasa «Bekor qilish» kirishni darhol yopadi.
 */
final class ReportRequestResource extends Resource
{
    protected static ?string $model = ReportRequest::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 5;

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('to‘lov');
    }

    public static function getPluralModelLabel(): string
    {
        return __('To‘lovlar');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ReportRequest::query()->whereIn('status', [ReportRequestStatus::Paid->value, ReportRequestStatus::AwaitingPayment->value, ReportRequestStatus::New->value])->count();

        return $n > 0 ? (string) $n : null;
    }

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('№')->formatStateUsing(static fn (int $state): string => 'AT-'.str_pad((string) $state, 5, '0', STR_PAD_LEFT)),
                TextColumn::make('created_at')->label(__('Sana'))->dateTime('d.m.Y H:i'),
                TextColumn::make('type')->label(__('Kim'))
                    ->formatStateUsing(static fn (ReportRequest $record): string => $record->share_link_id === null
                        ? __('Bank (VIN so‘rovi)')
                        : ($record->type === ReportRequest::TYPE_BANK ? __('Bank / tashkilot') : __('Jismoniy shaxs')))
                    ->description(static fn (ReportRequest $record): ?string => $record->organization),
                TextColumn::make('vin')->label('VIN')->fontFamily('mono')->searchable(),
                TextColumn::make('amount')->label(__('Summa'))->formatStateUsing(static fn (int $state): string => $state > 0 ? number_format($state, 0, '.', ' ').' '.__("so'm") : __('Bepul')),
                TextColumn::make('channel')->label(__('Usul'))->formatStateUsing(static fn (?string $state): string => match ($state) {
                    'payme' => 'Payme', 'click' => 'Click', 'transfer' => __('O‘tkazma'), default => '—',
                }),
                TextColumn::make('status')->label(__('Holat'))->badge()
                    ->formatStateUsing(static fn (ReportRequestStatus $state): string => $state->label())
                    ->color(static fn (ReportRequestStatus $state): string => $state->color()),
                TextColumn::make('access_until')->label(__('Ochiq gacha'))->dateTime('d.m.Y H:i')->placeholder('—'),
                TextColumn::make('contact_name')->label(__('Aloqa'))->placeholder('—')
                    ->description(static fn (ReportRequest $record): ?string => $record->phone !== null ? PhoneNormalizer::display($record->phone) : null),
                TextColumn::make('admin_note')->label(__('Izoh'))->wrap()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Holat'))->options(ReportRequestStatus::options()),
            ])
            ->recordActions([
                Action::make('confirm')
                    ->label(__('Pul tushdi'))
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static fn (ReportRequest $record): bool => $record->status === ReportRequestStatus::AwaitingPayment || ($record->status === ReportRequestStatus::Paid && $record->admin_note !== null))
                    ->action(static function (ReportRequest $record): void {
                        $old = ['status' => $record->status->value, 'admin_note' => $record->admin_note];
                        $record->update([
                            'status' => ReportRequestStatus::Paid,
                            'paid_at' => $record->paid_at ?? now(),
                            'access_until' => $record->share_link_id !== null ? ($record->access_until ?? now()->addHours(Pricing::accessHours())) : null,
                            'admin_note' => null,
                        ]);
                        self::audit('report_request.confirmed', $record, $old);
                    }),
                Action::make('sent')
                    ->label(__('Hisobot yuborildi'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(static fn (ReportRequest $record): bool => $record->share_link_id === null && in_array($record->status, [ReportRequestStatus::New, ReportRequestStatus::Paid], true))
                    ->action(static function (ReportRequest $record): void {
                        $old = ['status' => $record->status->value];
                        $record->update(['status' => ReportRequestStatus::Sent, 'sent_at' => now()]);
                        self::audit('report_request.sent', $record, $old);
                    }),
                Action::make('cancel')
                    ->label(__('Bekor qilish'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('Pul tushmagan bo‘lsa bekor qiling — havola kirishi darhol yopiladi.'))
                    ->visible(static fn (ReportRequest $record): bool => $record->status !== ReportRequestStatus::Cancelled && $record->status !== ReportRequestStatus::Sent)
                    ->action(static function (ReportRequest $record): void {
                        $old = ['status' => $record->status->value];
                        $record->update(['status' => ReportRequestStatus::Cancelled, 'access_until' => $record->access_until !== null ? now() : null]);
                        self::audit('report_request.cancelled', $record, $old);
                    }),
            ]);
    }

    /**
     * @param  array<string, mixed>  $old
     */
    private static function audit(string $action, ReportRequest $record, array $old): void
    {
        $user = Auth::user();
        AuditLogger::log($action, $record, $old, ['status' => $record->status->value], $user instanceof User ? $user : null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReportRequests::route('/'),
        ];
    }
}
