<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\TrustResult;
use BackedEnum;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use WeakMap;

/**
 * Admin panel uchun umumiy UI yordamchilari: enum badge'lari, Action chaqiruvini
 * DomainException'dan himoyalash, ishonch bayroqlari matni.
 */
final class AdminUi
{
    /** @var WeakMap<ServiceVisit, TrustResult>|null */
    private static ?WeakMap $trustCache = null;

    /**
     * TrustScore natijasi — bitta so'rov davomida har tashrif uchun bir marta hisoblanadi.
     */
    public static function trust(ServiceVisit $visit): TrustResult
    {
        self::$trustCache ??= new WeakMap;

        return self::$trustCache[$visit] ??= $visit->trust();
    }

    /**
     * Action'ni bajaradi. Biznes xatosi bo'lsa — foydalanuvchiga o'zbekcha bildirishnoma.
     *
     * @param  Closure(): mixed  $callback
     */
    public static function run(Closure $callback, string $successTitle, ?string $successBody = null): bool
    {
        try {
            $callback();
        } catch (DomainException|InvalidArgumentException $e) {
            Notification::make()
                ->title(__('Amal bajarilmadi'))
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return false;
        }

        Notification::make()
            ->title($successTitle)
            ->body($successBody)
            ->success()
            ->send();

        return true;
    }

    /**
     * Panelga kirgan foydalanuvchi (Action'larning $actor argumenti).
     */
    public static function actor(): User
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            throw new AuthorizationException(__('Avval tizimga kiring.'));
        }

        return $user;
    }

    public static function label(mixed $state): ?string
    {
        if ($state instanceof BackedEnum && method_exists($state, 'label')) {
            return $state->label();
        }

        if ($state === null || $state === '') {
            return null;
        }

        return is_scalar($state) ? (string) $state : null;
    }

    public static function color(mixed $state): string
    {
        if ($state instanceof BackedEnum && method_exists($state, 'color')) {
            return $state->color();
        }

        return 'gray';
    }

    public static function flagLabel(string $flag): string
    {
        return match ($flag) {
            'workshop_unverified' => __('Ustaxona tasdiqlanmagan'),
            'workshop_blocked' => __('Ustaxona bloklangan'),
            'self_confirmed' => __("Usta o'zi tasdiqlagan"),
            'not_confirmed' => __('Tasdiqlanmagan'),
            'no_owner_ack' => __('Ega tasdiqlamagan'),
            'no_evidence' => __("Dalil yo'q"),
            'entered_late' => __('Kech kiritilgan'),
            'odometer_anomaly' => __('Probeg anomaliyasi'),
            'open_dispute' => __('Ochiq nizo'),
            'dispute_rejected' => __('Nizo rad etilgan'),
            'dispute_upheld' => __('Nizo qanoatlantirilgan'),
            'corrected' => __('Tuzatish kiritilgan'),
            default => $flag,
        };
    }

    /**
     * JSON qiymatni xavfsiz <pre> blokiga aylantiradi.
     */
    public static function jsonBlock(mixed $value): string
    {
        if ($value === null || $value === []) {
            return '<span style="opacity:.6">—</span>';
        }

        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            Log::warning('Audit JSON ko‘rinishini tayyorlab bo‘lmadi.');
            $json = '—';
        }

        return '<pre style="margin:0;max-height:24rem;overflow:auto;white-space:pre-wrap;word-break:break-word;'
            .'font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.6;'
            .'padding:12px;border-radius:12px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.2)">'
            .e($json)
            .'</pre>';
    }
}
