<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

use App\Exceptions\DomainException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Action'lardan kelgan DomainException'ni foydalanuvchiga chiroyli bildirishnoma qilib ko'rsatadi.
 */
final class DomainGuard
{
    /**
     * Filament amal/sahifa jarayoni ichida: xato bo'lsa bildirishnoma va Halt (modal/forma ochiq qoladi).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainException $e) {
            self::notify($e);

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /**
     * Oddiy Livewire metodlari uchun: xato bo'lsa bildirishnoma va null.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T|null
     */
    public static function attempt(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainException $e) {
            self::notify($e);

            return null;
        }
    }

    public static function notify(DomainException $e): void
    {
        Notification::make()
            ->danger()
            ->title(__('Amal bajarilmadi'))
            ->body($e->getMessage())
            ->persistent()
            ->send();
    }
}
