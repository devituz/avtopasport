<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits;

use App\Actions\Services\ConfirmVisit;
use App\Actions\Services\CreateCorrection;
use App\Actions\Services\RejectVisit;
use App\Actions\Services\SubmitVisit;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\ServiceVisit;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Tashrif holat amallari — jadvalda ham, ko'rish sahifasida ham ishlatiladi.
 * Har biri: policy (->authorize) + qayta Gate::authorize + faqat app/Actions chaqiruvi.
 */
final class VisitActions
{
    public static function submit(bool $redirectToView = false): Action
    {
        return Action::make('submit')
            ->label(__('Tasdiqqa yuborish'))
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->authorize('submit')
            ->requiresConfirmation()
            ->modalHeading(__('Tashrifni tasdiqqa yuborasizmi?'))
            ->modalDescription(__("Yuborilgandan keyin ishlarni o'zgartirib bo'lmaydi. Ustaxona admini tasdiqlaydi yoki sabab bilan qaytaradi."))
            ->modalSubmitActionLabel(__('Yuborish'))
            ->action(static function (ServiceVisit $record, Action $action) use ($redirectToView): void {
                $user = self::user();
                Gate::authorize('submit', $record);

                $visit = DomainGuard::run(static fn (): ServiceVisit => app(SubmitVisit::class)->handle($user, $record));

                $record->refresh();

                $notification = Notification::make()->success()->title(__('Tashrif tasdiqqa yuborildi'));

                if ($visit->odometer_anomaly) {
                    $notification->warning()->body(__('Diqqat: probeg oldingi tasdiqlangan yozuvdan kam — yozuv anomaliya belgisi bilan saqlandi.'));
                } elseif ($visit->entered_late) {
                    $notification->body(__('Yozuv 30 kundan kech kiritilgani belgilandi.'));
                }

                $notification->send();

                if ($redirectToView) {
                    $action->redirect(ServiceVisitResource::getUrl('view', ['record' => $record]));
                }
            });
    }

    public static function confirm(): Action
    {
        return Action::make('confirm')
            ->label(__('Tasdiqlash'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->authorize('confirm')
            ->requiresConfirmation()
            ->modalHeading(__('Tashrifni tasdiqlaysizmi?'))
            ->modalDescription(static fn (ServiceVisit $record): string => (int) $record->created_by_user_id === (int) Auth::id()
                ? __("Bu tashrifni o'zingiz yaratgansiz — yozuv \"o'zi tasdiqlagan\" belgisi bilan saqlanadi. Tasdiqlangan yozuvni o'zgartirib bo'lmaydi.")
                : __("Tasdiqlangan yozuv mashina tarixiga qo'shiladi va o'zgartirilmaydi. Egasiga xabar boradi."))
            ->modalSubmitActionLabel(__('Tasdiqlash'))
            ->action(static function (ServiceVisit $record): void {
                $user = self::user();
                Gate::authorize('confirm', $record);

                DomainGuard::run(static fn (): ServiceVisit => app(ConfirmVisit::class)->handle($user, $record));

                $record->refresh();

                Notification::make()->success()->title(__('Tashrif tasdiqlandi'))->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label(__('Qaytarish'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->authorize('reject')
            ->modalHeading(__('Tashrifni ustaga qaytarish'))
            ->modalDescription(__('Tashrif qoralamaga qaytadi, usta tuzatib qayta yuboradi.'))
            ->modalSubmitActionLabel(__('Qaytarish'))
            ->modalWidth(Width::Large)
            ->schema([
                Textarea::make('reason')
                    ->label(__('Sabab'))
                    ->required()
                    ->minLength(5)
                    ->maxLength(1000)
                    ->rows(3)
                    ->placeholder(__("Masalan: probeg noto'g'ri kiritilgan, chek surati yo'q")),
            ])
            ->action(static function (ServiceVisit $record, array $data): void {
                $user = self::user();
                Gate::authorize('reject', $record);

                DomainGuard::run(static fn (): ServiceVisit => app(RejectVisit::class)->handle($user, $record, (string) $data['reason']));

                $record->refresh();

                Notification::make()->success()->title(__('Tashrif qoralamaga qaytarildi'))->send();
            });
    }

    public static function correction(): Action
    {
        return Action::make('createCorrection')
            ->label(__('Tuzatish kiritish'))
            ->icon('heroicon-o-pencil-square')
            ->color('warning')
            ->authorize('createCorrection')
            // Bir yozuvga bitta tuzatish (CreateCorrection): tuzatish bor bo'lsa — ishlamaydigan tugma ko'rsatilmaydi (§14.4).
            ->visible(static fn (ServiceVisit $record): bool => ! $record->correction()->exists())
            ->modalHeading(__('Tuzatish yozuvi'))
            ->modalDescription(__("Asl yozuv o'zgarmaydi — \"tuzatilgan\" belgisi bilan qoladi. Yangi qoralama yaratiladi, uni yuborib tasdiqlaysiz."))
            ->modalSubmitActionLabel(__('Qoralama yaratish'))
            ->modalWidth(Width::FourExtraLarge)
            ->fillForm(static fn (ServiceVisit $record): array => [
                'visit_date' => $record->visit_date->toDateString(),
                'odometer_km' => $record->odometer_km,
                'workshop_note' => $record->getAttribute('workshop_note'),
                'items' => VisitForm::itemsState($record),
            ])
            ->schema([
                ...VisitForm::details(),
                VisitForm::items(),
            ])
            ->action(static function (ServiceVisit $record, array $data, Action $action): void {
                $user = self::user();
                Gate::authorize('createCorrection', $record);

                $correction = DomainGuard::run(static fn (): ServiceVisit => app(CreateCorrection::class)->handle($user, $record, VisitForm::visitPayload($data)));

                Notification::make()
                    ->success()
                    ->title(__('Tuzatish qoralamasi yaratildi'))
                    ->body(__('Tekshirib, tasdiqqa yuboring.'))
                    ->send();

                $action->redirect(ServiceVisitResource::getUrl('view', ['record' => $correction]));
            });
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
